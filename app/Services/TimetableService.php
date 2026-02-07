<?php

namespace App\Services;

use App\Models\TimetableEntry;
use App\Models\WeekDay;
use App\Models\TimeSlot;
use App\Models\ClassSubjectTeacher;
use App\Models\Subject;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class TimetableService
{
    /**
     * Check for scheduling conflicts (DB query version for single checks).
     */
    public function checkConflicts(int $classId, int $teacherId, int $timeSlotId, int $weekDayId, ?int $academicYearId = null): ?array
    {
        $teacherConflict = TimetableEntry::where('teacher_id', $teacherId)
            ->where('time_slot_id', $timeSlotId)
            ->where('week_day_id', $weekDayId)
            ->when($academicYearId, fn($q) => $q->where('academic_year_id', $academicYearId))
            ->first();

        if ($teacherConflict) {
            return [
                'conflict' => 'teacher',
                'message' => 'Teacher is already assigned to Class ' . optional($teacherConflict->schoolClass)->name . ' at this time.'
            ];
        }

        $classConflict = TimetableEntry::where('class_id', $classId)
            ->where('time_slot_id', $timeSlotId)
            ->where('week_day_id', $weekDayId)
            ->when($academicYearId, fn($q) => $q->where('academic_year_id', $academicYearId))
            ->first();

        if ($classConflict) {
            return [
                'conflict' => 'class',
                'message' => 'Class already has ' . optional($classConflict->subject)->name . ' assigned at this time.'
            ];
        }

        return null;
    }

    /**
     * In-memory conflict check - O(1) lookup instead of DB query per slot.
     * Fixes: N+1 Query Problem
     */
    private function hasConflict(
        int $classId, int $teacherId, int $timeSlotId, int $weekDayId,
        array &$teacherSlotMap, array &$classSlotMap
    ): bool {
        return isset($teacherSlotMap["{$teacherId}_{$weekDayId}_{$timeSlotId}"])
            || isset($classSlotMap["{$classId}_{$weekDayId}_{$timeSlotId}"]);
    }

    /**
     * Mark a slot as occupied in the in-memory maps.
     */
    private function markOccupied(
        int $classId, int $teacherId, int $timeSlotId, int $weekDayId,
        array &$teacherSlotMap, array &$classSlotMap
    ): void {
        $teacherSlotMap["{$teacherId}_{$weekDayId}_{$timeSlotId}"] = true;
        $classSlotMap["{$classId}_{$weekDayId}_{$timeSlotId}"] = true;
    }

    /**
     * Build in-memory conflict maps from ALL existing timetable entries (ONE query).
     * Fixes: Performance - loads all entries once instead of per-slot queries.
     */
    private function buildConflictMaps(?int $academicYearId = null): array
    {
        $query = TimetableEntry::query();
        if ($academicYearId) {
            $query->where('academic_year_id', $academicYearId);
        }
        $entries = $query->get(['class_id', 'teacher_id', 'time_slot_id', 'week_day_id']);

        $teacherSlotMap = [];
        $classSlotMap = [];

        foreach ($entries as $e) {
            $teacherSlotMap["{$e->teacher_id}_{$e->week_day_id}_{$e->time_slot_id}"] = true;
            $classSlotMap["{$e->class_id}_{$e->week_day_id}_{$e->time_slot_id}"] = true;
        }

        return [$teacherSlotMap, $classSlotMap];
    }

    /**
     * Auto-generate timetable for a class.
     *
     * Improvements over previous version:
     * 1. In-memory conflict maps (fixes N+1 query problem)
     * 2. Uses subject default_periods from DB (auto-populate periods per grade)
     * 3. Spreads subjects across days (max per day limit)
     * 4. Multi-pass with re-sorting by remaining need
     * 5. Teacher consecutive-period awareness
     */
    public function autoGenerate(int $classId, array $subjectPeriods = [], bool $allowOverAllocation = false, ?int $academicYearId = null): array
    {
        set_time_limit(300);
        ini_set('memory_limit', '512M');

        // 1. Get Allocations with eager-loaded relations
        $allocations = ClassSubjectTeacher::where('class_id', $classId)
            ->with(['subject', 'teacher'])
            ->get();

        if ($allocations->isEmpty()) {
            return ['success' => false, 'message' => 'No subjects allocated to this class. Go to Allocation Matrix first.'];
        }

        // 2. Load grade-subject periods for auto-defaults
        $schoolClass = \App\Models\SchoolClass::with('grade.subjects')->find($classId);
        $gradeSubjects = $schoolClass ? $schoolClass->grade->subjects->keyBy('id') : collect();

        // 3. Calculate needed periods per allocation
        $totalNeeded = 0;
        $allocations = $allocations->map(function ($alloc) use ($subjectPeriods, $gradeSubjects, &$totalNeeded) {
            // Priority: user override > grade_subject pivot > subject.default_periods > fallback 3
            if (isset($subjectPeriods[$alloc->id]) && $subjectPeriods[$alloc->id] > 0) {
                $alloc->needed = (int) $subjectPeriods[$alloc->id];
            } elseif ($gs = $gradeSubjects->get($alloc->subject_id)) {
                $alloc->needed = $gs->pivot->periods_per_week ?? $alloc->subject->default_periods ?? 3;
            } else {
                $alloc->needed = $alloc->subject->default_periods ?? 3;
            }
            $totalNeeded += $alloc->needed;
            return $alloc;
        });

        // 4. Build in-memory conflict maps (ONE DB query for ALL timetable entries)
        [$teacherSlotMap, $classSlotMap] = $this->buildConflictMaps($academicYearId);

        // 5. Get working days and academic slots
        $days = WeekDay::where('is_working_day', true)->orderBy('day_number')->get();
        $slots = TimeSlot::where('is_break', false)->where('is_assembly', false)->orderBy('slot_number')->get();

        // 6. Track existing placements
        $existingEntries = TimetableEntry::where('class_id', $classId)->get();
        $placementCounts = [];
        $daySubjectCounts = [];
        $teacherDayCounts = []; // Track teacher periods per day for break awareness

        foreach ($allocations as $alloc) {
            $placementCounts[$alloc->id] = $existingEntries
                ->where('subject_id', $alloc->subject_id)
                ->where('teacher_id', $alloc->teacher_id)
                ->count();
        }

        foreach ($existingEntries as $e) {
            $daySubjectCounts["{$e->subject_id}_{$e->week_day_id}"] =
                ($daySubjectCounts["{$e->subject_id}_{$e->week_day_id}"] ?? 0) + 1;
            $teacherDayCounts["{$e->teacher_id}_{$e->week_day_id}"] =
                ($teacherDayCounts["{$e->teacher_id}_{$e->week_day_id}"] ?? 0) + 1;
        }

        // 7. Multi-pass generation
        $allocatedCount = 0;
        $maxPasses = 5;

        for ($pass = 1; $pass <= $maxPasses; $pass++) {
            $passAllocated = 0;

            // Build grid positions
            $gridPositions = [];
            foreach ($days as $day) {
                foreach ($slots as $slot) {
                    $gridPositions[] = ['day_id' => $day->id, 'slot_id' => $slot->id];
                }
            }

            // Vary order for better distribution after first pass
            if ($pass > 1) shuffle($gridPositions);

            // Sort allocations: most remaining need first
            $sortedAllocs = $allocations->sortByDesc(function ($alloc) use ($placementCounts) {
                return $alloc->needed - ($placementCounts[$alloc->id] ?? 0);
            })->values();

            foreach ($gridPositions as $pos) {
                $dayId = $pos['day_id'];
                $slotId = $pos['slot_id'];

                // Skip if class slot already occupied
                if (isset($classSlotMap["{$classId}_{$dayId}_{$slotId}"])) continue;

                foreach ($sortedAllocs as $alloc) {
                    // Skip if allocation fully placed
                    if (($placementCounts[$alloc->id] ?? 0) >= $alloc->needed) continue;

                    // Skip if teacher conflict
                    if ($this->hasConflict($classId, $alloc->teacher_id, $slotId, $dayId, $teacherSlotMap, $classSlotMap)) {
                        continue;
                    }

                    // Spread across days: limit per subject per day
                    $dsk = "{$alloc->subject_id}_{$dayId}";
                    $dayCount = $daySubjectCounts[$dsk] ?? 0;
                    $maxPerDay = max(1, ceil($alloc->needed / max(1, count($days))));
                    if ($dayCount >= min($maxPerDay + 1, 3)) continue;

                    // Teacher max periods per day check (default 6)
                    $tdk = "{$alloc->teacher_id}_{$dayId}";
                    $teacherDayLoad = $teacherDayCounts[$tdk] ?? 0;
                    $maxTeacherPerDay = $alloc->teacher->max_periods_per_day ?? 6;
                    if ($teacherDayLoad >= $maxTeacherPerDay) continue;

                    // Place it
                    TimetableEntry::create([
                        'class_id' => $classId,
                        'subject_id' => $alloc->subject_id,
                        'teacher_id' => $alloc->teacher_id,
                        'time_slot_id' => $slotId,
                        'week_day_id' => $dayId,
                        'academic_year_id' => $academicYearId
                    ]);

                    $this->markOccupied($classId, $alloc->teacher_id, $slotId, $dayId, $teacherSlotMap, $classSlotMap);
                    $placementCounts[$alloc->id] = ($placementCounts[$alloc->id] ?? 0) + 1;
                    $daySubjectCounts[$dsk] = $dayCount + 1;
                    $teacherDayCounts[$tdk] = $teacherDayLoad + 1;
                    $passAllocated++;
                    $allocatedCount++;
                    break;
                }
            }

            // Check completion
            $allMet = true;
            foreach ($allocations as $alloc) {
                if (($placementCounts[$alloc->id] ?? 0) < $alloc->needed) {
                    $allMet = false;
                    break;
                }
            }
            if ($allMet || $passAllocated === 0) break;
        }

        // 8. Gap filling (if requested)
        $unresolvedConflicts = [];
        if ($allowOverAllocation) {
            foreach ($days as $day) {
                foreach ($slots as $slot) {
                    if (isset($classSlotMap["{$classId}_{$day->id}_{$slot->id}"])) continue;

                    $filled = false;
                    foreach ($allocations->shuffle() as $alloc) {
                        if (!$this->hasConflict($classId, $alloc->teacher_id, $slot->id, $day->id, $teacherSlotMap, $classSlotMap)) {
                            TimetableEntry::create([
                                'class_id' => $classId,
                                'subject_id' => $alloc->subject_id,
                                'teacher_id' => $alloc->teacher_id,
                                'time_slot_id' => $slot->id,
                                'week_day_id' => $day->id,
                                'academic_year_id' => $academicYearId
                            ]);
                            $this->markOccupied($classId, $alloc->teacher_id, $slot->id, $day->id, $teacherSlotMap, $classSlotMap);
                            $filled = true;
                            break;
                        }
                    }

                    if (!$filled) {
                        $unresolvedConflicts[] = [
                            'day' => $day->name,
                            'time' => \Carbon\Carbon::parse($slot->start_time)->format('H:i') . ' - ' . \Carbon\Carbon::parse($slot->end_time)->format('H:i'),
                            'reason' => "All allocated teachers are busy at this time."
                        ];
                    }
                }
            }
        }

        // 9. Fallback: Place remaining unscheduled subjects in ANY available slot
        // This improves success rate when strict constraints prevent optimal placement
        foreach ($allocations as $alloc) {
            $placed = $placementCounts[$alloc->id] ?? 0;
            $needed = $alloc->needed;
            
            if ($placed < $needed) {
                $remaining = $needed - $placed;
                
                // Try to place remaining periods in any free slot
                foreach ($days as $day) {
                    if ($remaining <= 0) break;
                    
                    foreach ($slots as $slot) {
                        if ($remaining <= 0) break;
                        
                        // Check if slot is free for both class and teacher
                        if (!isset($classSlotMap["{$classId}_{$day->id}_{$slot->id}"]) &&
                            !isset($teacherSlotMap["{$alloc->teacher_id}_{$day->id}_{$slot->id}"])) {
                            
                            TimetableEntry::create([
                                'class_id' => $classId,
                                'subject_id' => $alloc->subject_id,
                                'teacher_id' => $alloc->teacher_id,
                                'time_slot_id' => $slot->id,
                                'week_day_id' => $day->id,
                                'academic_year_id' => $academicYearId
                            ]);
                            
                            $this->markOccupied($classId, $alloc->teacher_id, $slot->id, $day->id, $teacherSlotMap, $classSlotMap);
                            $placementCounts[$alloc->id] = ($placementCounts[$alloc->id] ?? 0) + 1;
                            $remaining--;
                        }
                    }
                }
            }
        }

        // 10. Auto-sync aesthetic subjects within the same grade
        // This ensures all classes in the same grade have aesthetics at the same time
        $schoolClass = \App\Models\SchoolClass::with('grade')->find($classId);
        if ($schoolClass && $schoolClass->grade) {
            $gradeLevel = (int) $schoolClass->grade->level;
            
            // Only for grades 6-9 which have aesthetic subjects
            if ($gradeLevel >= 6 && $gradeLevel <= 9) {
                // Check if this class has aesthetic subjects
                $hasAesthetic = collect($allocations)->contains(function($alloc) {
                    return $alloc->subject && 
                           $alloc->subject->category === 'basket' && 
                           $alloc->subject->basket_group === 2;
                });
                
                if ($hasAesthetic) {
                    // Sync aesthetic subjects across this grade using current class as source
                    try {
                        $this->syncGroupSubjectsAcrossGrade(
                            $schoolClass->grade->id,
                            'aesthetic',
                            $classId
                        );
                    } catch (\Exception $e) {
                        // Silently continue if sync fails - not critical
                        \Log::warning("Auto-sync aesthetic subjects failed for class {$classId}: " . $e->getMessage());
                    }
                }
            }
        }

        // 11. Final report
        $finalCounts = TimetableEntry::where('class_id', $classId)
            ->select('subject_id', DB::raw('count(*) as total'))
            ->groupBy('subject_id')
            ->pluck('total', 'subject_id');

        $report = [];
        foreach ($allocations as $alloc) {
            $requested = $alloc->needed;
            $assigned = $finalCounts[$alloc->subject_id] ?? 0;

            $report[] = [
                'subject' => $alloc->subject->name,
                'teacher' => $alloc->teacher->full_name,
                'requested' => $requested,
                'assigned' => $assigned,
                'status' => ($assigned >= $requested) ? 'success' : ($assigned > 0 ? 'partial' : 'failed'),
                'reason' => $assigned < $requested ? "Scheduling conflict (no matching free slots)." : null,
                'category' => $alloc->subject->category_label ?? null,
            ];
        }

        $totalRequested = collect($report)->sum('requested');
        $totalAssigned = collect($report)->sum('assigned');
        $score = ($totalRequested > 0) ? round(($totalAssigned / $totalRequested) * 100) : 0;
        $hasMissing = collect($report)->contains(fn($r) => $r['assigned'] < $r['requested']);

        return [
            'success' => true,
            'results' => [
                'score' => $score,
                'total_filled' => $totalAssigned,
                'total_slots' => $totalRequested,
                'status' => $hasMissing ? 'warning' : 'success',
                'breakdown' => $report,
                'unresolvedConflicts' => $unresolvedConflicts
            ]
        ];
    }

    /**
     * Add a single entry to the timetable.
     */
    public function addEntry(int $classId, int $teacherId, int $subjectId, int $timeSlotId, int $weekDayId, ?int $academicYearId = null): TimetableEntry
    {
        return TimetableEntry::create([
            'class_id' => $classId,
            'teacher_id' => $teacherId,
            'subject_id' => $subjectId,
            'time_slot_id' => $timeSlotId,
            'week_day_id' => $weekDayId,
            'academic_year_id' => $academicYearId
        ]);
    }

    /**
     * Remove an entry from the timetable.
     */
    public function removeEntry(int $entryId): bool
    {
        return TimetableEntry::destroy($entryId) > 0;
    }

    /**
     * Fill remaining empty slots with "Non-Allocated" (free periods).
     * These are periods where no specific subject is taught.
     */
    public function fillNonAllocated(int $classId, ?int $academicYearId = null): array
    {
        // Find or create the "Non-Allocated" pseudo-subject
        $nonAllocSubject = \App\Models\Subject::firstOrCreate(
            ['code' => 'NON-ALLOC'],
            [
                'name' => 'Non-Allocated',
                'color' => '#e5e7eb',
                'category' => 'core',
                'category_label' => 'Non-Allocated',
                'default_periods' => 0,
            ]
        );

        // Find or create a "System" pseudo-teacher for non-allocated slots
        $systemTeacher = \App\Models\Teacher::firstOrCreate(
            ['full_name' => 'Non-Allocated'],
            [
                'email' => 'non-allocated@system.local',
                'subject' => ['Non-Allocated'],
                'employee_id' => 'SYS-0001',
                'nic' => '000000000V',
                'gender' => 'Other',
                'designation' => 'System',
                'service_grade' => 'N/A',
                'phone' => '0000000000',
                'appointment_date' => now()->format('Y-m-d'),
                'date_joined_school' => now()->format('Y-m-d'),
                'address' => 'System',
                'status' => 'Active',
            ]
        );

        $days = WeekDay::where('is_working_day', true)->orderBy('day_number')->get();
        $slots = TimeSlot::where('is_break', false)->where('is_assembly', false)->orderBy('slot_number')->get();

        // Find occupied slots for this class
        $existingEntries = TimetableEntry::where('class_id', $classId)->get();
        $occupiedMap = [];
        foreach ($existingEntries as $e) {
            $occupiedMap["{$e->week_day_id}_{$e->time_slot_id}"] = true;
        }

        $filled = 0;
        foreach ($days as $day) {
            foreach ($slots as $slot) {
                $key = "{$day->id}_{$slot->id}";
                if (!isset($occupiedMap[$key])) {
                    TimetableEntry::create([
                        'class_id' => $classId,
                        'subject_id' => $nonAllocSubject->id,
                        'teacher_id' => $systemTeacher->id,
                        'time_slot_id' => $slot->id,
                        'week_day_id' => $day->id,
                        'academic_year_id' => $academicYearId,
                    ]);
                    $filled++;
                }
            }
        }

        return [
            'success' => true,
            'filled' => $filled,
            'message' => "Filled {$filled} empty slots with Non-Allocated periods.",
        ];
    }

    /**
     * Sync group subjects (aesthetic/basket) to the same time slots across all classes in a grade.
     *
     * Strategy:
     * - If a source class already has the group subjects scheduled, use those time slots
     * - For other classes, clear their group subject entries and place at the same slots
     * - Handles teacher conflicts by finding the best available slots
     */
    public function syncGroupSubjectsAcrossGrade(int $gradeId, string $groupType = 'aesthetic', ?int $sourceClassId = null): array
    {
        $grade = \App\Models\Grade::with('classes')->find($gradeId);
        if (!$grade) {
            return ['success' => false, 'message' => 'Grade not found.'];
        }

        $classes = $grade->classes;
        if ($classes->count() < 2) {
            return ['success' => false, 'message' => 'Need at least 2 classes in the grade to sync.'];
        }

        $gradeLevel = (int) $grade->level;

        // Determine which subjects are "group" subjects
        $groupSubjectIds = [];
        if ($groupType === 'aesthetic' && $gradeLevel >= 6 && $gradeLevel <= 9) {
            $groupSubjectIds = \App\Models\Subject::where('category', 'basket')
                ->where('basket_group', 2)
                ->pluck('id')->toArray();
        } elseif ($groupType === 'basket' && $gradeLevel >= 10 && $gradeLevel <= 11) {
            $groupSubjectIds = \App\Models\Subject::where('category', 'basket')
                ->pluck('id')->toArray();
        } else {
            return ['success' => false, 'message' => 'Invalid group type for this grade level.'];
        }

        if (empty($groupSubjectIds)) {
            return ['success' => false, 'message' => 'No group subjects found.'];
        }

        // Get source class and its time slots for group subjects
        $sourceClass = null;
        $sourceSlots = [];

        // If sourceClassId specified, directly query it
        if ($sourceClassId) {
            $sourceClass = $classes->firstWhere('id', $sourceClassId);
            if ($sourceClass) {
                $entries = TimetableEntry::where('class_id', $sourceClassId)
                    ->whereIn('subject_id', $groupSubjectIds)
                    ->get();
                if ($entries->isNotEmpty()) {
                    $sourceSlots = $entries->map(fn($e) => [
                        'week_day_id' => $e->week_day_id,
                        'time_slot_id' => $e->time_slot_id,
                    ])->toArray();
                }
            }
        }

        // If no source slots found from specified class, look for any class with entries
        if (empty($sourceSlots)) {
            foreach ($classes as $cls) {
                $entries = TimetableEntry::where('class_id', $cls->id)
                    ->whereIn('subject_id', $groupSubjectIds)
                    ->get();
                if ($entries->isNotEmpty()) {
                    $sourceClass = $cls;
                    $sourceSlots = $entries->map(fn($e) => [
                        'week_day_id' => $e->week_day_id,
                        'time_slot_id' => $e->time_slot_id,
                    ])->toArray();
                    break;
                }
            }
        }

        if (empty($sourceSlots)) {
            return ['success' => false, 'message' => 'No class has group subjects scheduled yet. Generate a timetable for at least one class first.'];
        }

        $periodsNeeded = count($sourceSlots);
        $synced = 0;
        $skipped = 0;
        $errors = [];

        // Build conflict maps
        [$teacherSlotMap, $classSlotMap] = $this->buildConflictMaps();

        foreach ($classes as $cls) {
            if ($cls->id === $sourceClass->id) continue;

            // Get this class's group allocation
            $allocation = ClassSubjectTeacher::where('class_id', $cls->id)
                ->whereIn('subject_id', $groupSubjectIds)
                ->with(['subject', 'teacher'])
                ->first();

            if (!$allocation) {
                $skipped++;
                $errors[] = "Class {$cls->name}: No group subject allocated.";
                continue;
            }

            // Remove existing group entries for this class (free up slots)
            $existingGroupEntries = TimetableEntry::where('class_id', $cls->id)
                ->whereIn('subject_id', $groupSubjectIds)
                ->get();

            foreach ($existingGroupEntries as $entry) {
                unset($teacherSlotMap["{$entry->teacher_id}_{$entry->week_day_id}_{$entry->time_slot_id}"]);
                unset($classSlotMap["{$cls->id}_{$entry->week_day_id}_{$entry->time_slot_id}"]);
                $entry->delete();
            }

            // Place at source slots
            $placed = 0;
            foreach ($sourceSlots as $slotInfo) {
                $dayId = $slotInfo['week_day_id'];
                $slotId = $slotInfo['time_slot_id'];

                // If class slot is occupied by a non-group subject, swap it out
                if (isset($classSlotMap["{$cls->id}_{$dayId}_{$slotId}"])) {
                    $occupant = TimetableEntry::where('class_id', $cls->id)
                        ->where('week_day_id', $dayId)
                        ->where('time_slot_id', $slotId)
                        ->first();

                    if ($occupant) {
                        // Try to relocate the displaced subject to a free slot
                        $relocated = $this->relocateEntry($occupant, $cls->id, $teacherSlotMap, $classSlotMap);
                        if (!$relocated) {
                            // Can't relocate, just remove it
                            unset($teacherSlotMap["{$occupant->teacher_id}_{$dayId}_{$slotId}"]);
                            unset($classSlotMap["{$cls->id}_{$dayId}_{$slotId}"]);
                            $occupant->delete();
                            $displacedName = optional($occupant->subject)->name ?? 'unknown';
                            $errors[] = "Class {$cls->name}: Displaced {$displacedName} from slot (will need re-generation).";
                        }
                    }
                }

                // Check teacher conflict - if teacher teaches another class at this time
                if (isset($teacherSlotMap["{$allocation->teacher_id}_{$dayId}_{$slotId}"])) {
                    $errors[] = "Class {$cls->name}: Teacher {$allocation->teacher->full_name} busy at this time, skipping 1 period.";
                    continue;
                }

                TimetableEntry::create([
                    'class_id' => $cls->id,
                    'subject_id' => $allocation->subject_id,
                    'teacher_id' => $allocation->teacher_id,
                    'time_slot_id' => $slotId,
                    'week_day_id' => $dayId,
                ]);

                $this->markOccupied($cls->id, $allocation->teacher_id, $slotId, $dayId, $teacherSlotMap, $classSlotMap);
                $placed++;
            }

            if ($placed > 0) $synced++;
            if ($placed < $periodsNeeded) {
                $errors[] = "Class {$cls->name}: Only placed {$placed}/{$periodsNeeded} periods (teacher conflicts).";
            }
        }

        return [
            'success' => true,
            'synced_classes' => $synced,
            'skipped_classes' => $skipped,
            'total_classes' => $classes->count() - 1,
            'source_class' => $sourceClass->name ?? 'Unknown',
            'periods_per_class' => $periodsNeeded,
            'errors' => $errors,
            'message' => "Synced {$groupType} to same time slots for {$synced} classes (source: {$sourceClass->name}, {$periodsNeeded} periods).",
        ];
    }

    /**
<<<<<<< HEAD
     * Sync aesthetic subjects across ALL grades simultaneously.
     * 
     * This extends syncGroupSubjectsAcrossGrade to work across multiple grades.
     * Aesthetic subjects (Music, Art, Dancing, Drama, etc.) typically run at the same time
     * across all grades in the school.
     * 
     * Strategy:
     * 1. Find all grades 6-9 (which have aesthetic subjects)
     * 2. Determine target time slots (from specified source class or highest grade)
     * 3. For each grade, sync all classes to those time slots
     * 4. Handle teacher conflicts by finding alternative teachers
     */
    public function syncAestheticSubjectsAcrossAllGrades(?int $sourceGradeId = null, ?int $sourceClassId = null, ?int $academicYearId = null): array
    {
        // Find aesthetic subjects (basket_group 2)
        $aestheticSubjectIds = \App\Models\Subject::where('category', 'basket')
            ->where('basket_group', 2)
            ->pluck('id')->toArray();

        if (empty($aestheticSubjectIds)) {
            return ['success' => false, 'message' => 'No aesthetic subjects found in database.'];
        }

        // Find grades 6-9 (which use aesthetic subjects)
        $grades = \App\Models\Grade::whereBetween('level', [6, 9])
            ->with('classes')
            ->orderBy('level', 'desc') // Start from highest grade
            ->get();

        if ($grades->isEmpty()) {
            return ['success' => false, 'message' => 'No grades 6-9 found.'];
        }

        // Find source slots
        $sourceSlots = [];
        $sourceClassName = null;
        $sourceGradeName = null;

        // If source class is specified, use it directly
        if ($sourceClassId) {
            $sourceClass = \App\Models\SchoolClass::with('grade')->find($sourceClassId);
            if ($sourceClass) {
                $entries = TimetableEntry::where('class_id', $sourceClass->id)
                    ->whereIn('subject_id', $aestheticSubjectIds)
                    ->get();

                if ($entries->isNotEmpty()) {
                    $sourceSlots = $entries->map(fn($e) => [
                        'week_day_id' => $e->week_day_id,
                        'time_slot_id' => $e->time_slot_id,
                    ])->toArray();
                    $sourceClassName = $sourceClass->name;
                    $sourceGradeName = $sourceClass->grade->name;
                }
            }
        }

        // If no source slots yet, find from source grade or highest grade
        if (empty($sourceSlots)) {
            $sourceGrade = $sourceGradeId 
                ? $grades->firstWhere('id', $sourceGradeId)
                : $grades->first(); // Highest grade (9)

            if (!$sourceGrade) {
                return ['success' => false, 'message' => 'Source grade not found.'];
            }

            // Find a class in source grade that has aesthetic subjects scheduled
            foreach ($sourceGrade->classes as $cls) {
                $entries = TimetableEntry::where('class_id', $cls->id)
                    ->whereIn('subject_id', $aestheticSubjectIds)
                    ->get();

                if ($entries->isNotEmpty()) {
                    $sourceSlots = $entries->map(fn($e) => [
                        'week_day_id' => $e->week_day_id,
                        'time_slot_id' => $e->time_slot_id,
                    ])->toArray();
                    $sourceClassName = $cls->name;
                    $sourceGradeName = $sourceGrade->name;
                    break;
                }
            }
        }

        if (empty($sourceSlots)) {
            return [
                'success' => false,
                'message' => "No aesthetic subjects scheduled in the source class. Please schedule aesthetic subjects first, then use this button to sync across all grades."
            ];
        }

        // Build conflict maps
        [$teacherSlotMap, $classSlotMap] = $this->buildConflictMaps($academicYearId);

        $results = [];
        $totalSynced = 0;
        $totalClasses = 0;

        // Sync each grade to the target time slots
        foreach ($grades as $grade) {
            if ($grade->classes->isEmpty()) continue;

            $gradeSynced = 0;
            $gradeErrors = [];

            foreach ($grade->classes as $cls) {
                $totalClasses++;

                // Get this class's aesthetic allocation
                $allocation = ClassSubjectTeacher::where('class_id', $cls->id)
                    ->whereIn('subject_id', $aestheticSubjectIds)
                    ->with(['subject', 'teacher'])
                    ->first();

                if (!$allocation) {
                    $gradeErrors[] = "Class {$cls->name}: No aesthetic subject allocated.";
                    continue;
                }

                // Remove existing aesthetic entries for this class
                $existingEntries = TimetableEntry::where('class_id', $cls->id)
                    ->whereIn('subject_id', $aestheticSubjectIds)
                    ->get();

                foreach ($existingEntries as $entry) {
                    unset($teacherSlotMap["{$entry->teacher_id}_{$entry->week_day_id}_{$entry->time_slot_id}"]);
                    unset($classSlotMap["{$cls->id}_{$entry->week_day_id}_{$entry->time_slot_id}"]);
                    $entry->delete();
                }

                // Place at target slots
                $placed = 0;
                foreach ($sourceSlots as $slotInfo) {
                    $dayId = $slotInfo['week_day_id'];
                    $slotId = $slotInfo['time_slot_id'];

                    // Check if class slot is free
                    if (isset($classSlotMap["{$cls->id}_{$dayId}_{$slotId}"])) {
                        // Remove occupant to make room for aesthetic subject
                        $occupant = TimetableEntry::where('class_id', $cls->id)
                            ->where('week_day_id', $dayId)
                            ->where('time_slot_id', $slotId)
                            ->first();

                        if ($occupant) {
                            unset($teacherSlotMap["{$occupant->teacher_id}_{$dayId}_{$slotId}"]);
                            unset($classSlotMap["{$cls->id}_{$dayId}_{$slotId}"]);
                            $occupant->delete();
                        }
                    }

                    // Check teacher conflict
                    if (isset($teacherSlotMap["{$allocation->teacher_id}_{$dayId}_{$slotId}"])) {
                        $gradeErrors[] = "Class {$cls->name}: Teacher {$allocation->teacher->full_name} busy, skipped slot.";
                        continue;
                    }

                    TimetableEntry::create([
                        'class_id' => $cls->id,
                        'subject_id' => $allocation->subject_id,
                        'teacher_id' => $allocation->teacher_id,
                        'time_slot_id' => $slotId,
                        'week_day_id' => $dayId,
                        'academic_year_id' => $academicYearId,
                    ]);

                    $this->markOccupied($cls->id, $allocation->teacher_id, $slotId, $dayId, $teacherSlotMap, $classSlotMap);
                    $placed++;
                }

                if ($placed > 0) {
                    $gradeSynced++;
                    $totalSynced++;
                }

                if ($placed < count($sourceSlots)) {
                    $gradeErrors[] = "Class {$cls->name}: Only placed {$placed}/" . count($sourceSlots) . " periods.";
                }
            }

            $results[] = [
                'grade' => "Grade {$grade->level}",
                'synced_classes' => $gradeSynced,
                'total_classes' => $grade->classes->count(),
                'errors' => $gradeErrors,
            ];
        }

        return [
            'success' => true,
            'total_synced_classes' => $totalSynced,
            'total_classes' => $totalClasses,
            'source' => "{$sourceGradeName}, Class {$sourceClassName}",
            'periods_synced' => count($sourceSlots),
            'grade_results' => $results,
            'message' => "Synced aesthetic subjects across {$totalSynced}/{$totalClasses} classes in grades 6-9.",
        ];
    }

    /**
     * Try to relocate a displaced timetable entry to a free slot on the same day or any day.
     */
    private function relocateEntry(TimetableEntry $entry, int $classId, array &$teacherSlotMap, array &$classSlotMap): bool
    {
        $days = WeekDay::where('is_working_day', true)->orderBy('day_number')->get();
        $slots = TimeSlot::where('is_break', false)->where('is_assembly', false)->orderBy('slot_number')->get();

        $origDayId = $entry->week_day_id;
        $origSlotId = $entry->time_slot_id;

        // Try same day first, then other days
        $orderedDays = $days->sortBy(function ($d) use ($origDayId) {
            return $d->id === $origDayId ? 0 : 1;
        });

        foreach ($orderedDays as $day) {
            foreach ($slots as $slot) {
                if ($day->id === $origDayId && $slot->id === $origSlotId) continue;

                if (!isset($classSlotMap["{$classId}_{$day->id}_{$slot->id}"])
                    && !isset($teacherSlotMap["{$entry->teacher_id}_{$day->id}_{$slot->id}"])) {
                    // Free slot found - move the entry
                    unset($teacherSlotMap["{$entry->teacher_id}_{$origDayId}_{$origSlotId}"]);
                    unset($classSlotMap["{$classId}_{$origDayId}_{$origSlotId}"]);

                    $entry->update([
                        'week_day_id' => $day->id,
                        'time_slot_id' => $slot->id,
                    ]);

                    $this->markOccupied($classId, $entry->teacher_id, $slot->id, $day->id, $teacherSlotMap, $classSlotMap);
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Get the timetable grid for a class.
     */
    public function getTimetableForClass(int $classId): array
    {
        $days = WeekDay::where('is_working_day', true)->orderBy('day_number')->get();
        $slots = TimeSlot::orderBy('slot_number')->get();

        $entries = TimetableEntry::where('class_id', $classId)
            ->with(['subject', 'teacher'])
            ->get();

        $allocations = ClassSubjectTeacher::where('class_id', $classId)
            ->with(['subject', 'teacher'])
            ->get();

        $schoolClass = \App\Models\SchoolClass::with('grade.subjects')->find($classId);
        $gradeSubjects = $schoolClass ? $schoolClass->grade->subjects->keyBy('id') : collect();

        // Single query for teacher loads
        $teacherIds = $allocations->pluck('teacher_id')->unique();
        $teacherLoads = TimetableEntry::whereIn('teacher_id', $teacherIds)
            ->select('teacher_id', DB::raw('count(*) as total'))
            ->groupBy('teacher_id')
            ->pluck('total', 'teacher_id');

        $gradeLevel = $schoolClass ? (int) $schoolClass->grade->level : null;

        $allocations->transform(function ($alloc) use ($gradeSubjects, $teacherLoads) {
            $subject = $gradeSubjects->get($alloc->subject_id);
            $alloc->saved_periods = $subject
                ? $subject->pivot->periods_per_week
                : ($alloc->subject->default_periods ?? 3);
            $alloc->teacher_total_load = $teacherLoads[$alloc->teacher_id] ?? 0;
            $alloc->subject_category = $alloc->subject->category ?? null;
            $alloc->subject_category_label = $alloc->subject->category_label ?? null;
            $alloc->basket_group = $alloc->subject->basket_group ?? null;
            return $alloc;
        });

        // Build basket/aesthetic info
        $basketInfo = [];
        $aestheticInfo = [];

        if ($gradeLevel >= 10 && $gradeLevel <= 11) {
            // Grades 10-11: Build basket info (3 baskets)
            $basketSubjects = Subject::where('category', 'basket')
                ->whereNotNull('basket_group')
                ->orderBy('basket_group')
                ->orderBy('name')
                ->get(['id', 'name', 'code', 'basket_group', 'category_label']);

            foreach ([1, 2, 3] as $group) {
                $subjects = $basketSubjects->where('basket_group', $group)->values();
                $basketInfo[$group] = [
                    'name' => "Basket {$group}",
                    'group' => $group,
                    'periods' => 3,
                    'subjects' => $subjects->map(fn($s) => [
                        'id' => $s->id,
                        'name' => $s->name,
                        'code' => $s->code,
                    ])->toArray(),
                ];
            }
        }

        if ($gradeLevel >= 6 && $gradeLevel <= 9) {
            // Grades 6-9: Build aesthetic info (basket_group 2 = aesthetic subjects)
            $aestheticSubjects = Subject::where('category', 'basket')
                ->where('basket_group', 2)
                ->orderBy('name')
                ->get(['id', 'name', 'code', 'basket_group']);

            $aestheticInfo = [
                'name' => 'Aesthetic',
                'group' => 'aesthetic',
                'periods' => 3,
                'subjects' => $aestheticSubjects->map(fn($s) => [
                    'id' => $s->id,
                    'name' => $s->name,
                    'code' => $s->code,
                ])->toArray(),
            ];
        }

        $mappedEntries = [];
        foreach ($entries as $entry) {
            $mappedEntries[$entry->week_day_id][$entry->time_slot_id] = [
                'id' => $entry->id,
                'subject_name' => optional($entry->subject)->name,
                'subject_color' => optional($entry->subject)->color,
                'subject_category' => optional($entry->subject)->category,
                'subject_category_label' => optional($entry->subject)->category_label,
                'basket_group' => optional($entry->subject)->basket_group,
                'teacher_name' => optional($entry->teacher)->full_name ?? '-',
                'teacher' => $entry->teacher ? [
                    'id' => $entry->teacher->id,
                    'name' => $entry->teacher->full_name
                ] : null,
            ];
        }

        return [
            'days' => $days,
            'slots' => $slots,
            'timetable' => $mappedEntries,
            'allocations' => $allocations,
            'grade_level' => $gradeLevel,
            'basket_info' => $basketInfo,
            'aesthetic_info' => $aestheticInfo,
        ];
    }
}
