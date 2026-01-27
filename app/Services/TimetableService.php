<?php

namespace App\Services;

use App\Models\TimetableEntry;
use App\Models\WeekDay;
use App\Models\TimeSlot;
use App\Models\ClassSubjectTeacher;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class TimetableService
{
    /**
     * Check for scheduling conflicts.
     * Returns true if there is a conflict, false otherwise.
     * 
     * @param int $classId
     * @param int $teacherId
     * @param int $timeSlotId
     * @param int $weekDayId
     * @param int|null $academicYearId
     * @return array|null Returns error array if conflict, null if safe.
     */
    public function checkConflicts(int $classId, int $teacherId, int $timeSlotId, int $weekDayId, ?int $academicYearId = null): ?array
    {
        // 1. Check strict Teacher Conflict (Teacher cannot be in 2 places)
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

        // 2. Check strict Class Conflict (Class cannot have 2 subjects)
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

        return null; // No conflicts
    }

    /**
     * Automatically generate a timetable for a specific class.
     * Tries to fill empty slots with allocated subjects.
     */
    /**
     * Automatically generate a timetable for a specific class.
     * Tries to fill empty slots with allocated subjects.
     * Retries up to 5 times to maximize coverage.
     */
    public function autoGenerate(int $classId, array $subjectPeriods = [], bool $allowOverAllocation = false, ?int $academicYearId = null): array
    {
        // --- STABILITY FIRST ---
        set_time_limit(300); // 5 Minutes
        ini_set('memory_limit', '512M');
        // -----------------------

        // 1. Get Allocations
        $allocations = ClassSubjectTeacher::where('class_id', $classId)
            ->with(['subject', 'teacher'])
            ->get();

        if ($allocations->isEmpty()) {
            return ['success' => false, 'message' => 'No subjects allocated to this class. Go to Allocation Matrix first.'];
        }

        // 2. Optimization: Hardest-First Heuristic
        $totalNeeded = 0;
        $teacherIds = $allocations->pluck('teacher_id')->unique();
        
        $teacherWorkloads = TimetableEntry::whereIn('teacher_id', $teacherIds)
            ->select('teacher_id', DB::raw('count(*) as total'))
            ->groupBy('teacher_id')
            ->pluck('total', 'teacher_id');

        $allocations = $allocations->map(function ($alloc) use ($subjectPeriods, $teacherWorkloads, &$totalNeeded) {
            $alloc->needed = $subjectPeriods[$alloc->id] ?? 5;
            $alloc->workload = $teacherWorkloads[$alloc->teacher_id] ?? 0;
            $totalNeeded += $alloc->needed;
            return $alloc;
        })->sortByDesc(function ($alloc) {
            return ($alloc->workload * 100) + $alloc->needed; 
        })->values();

        // 3. Incremental Generation (Phase 1: Strict Limits)
        // We will try to fill the schedule in multiple passes.
        $maxPasses = 10;
        $finalDetails = [];

        for ($i = 1; $i <= $maxPasses; $i++) {
            try {
                // Determine what's already filled
                $currentFilled = TimetableEntry::where('class_id', $classId)->count();
                if ($currentFilled >= $totalNeeded) {
                    break; // Done!
                }

                // Run a pass (It skips occupied slots automatically)
                $result = $this->runGenerationAttempt($classId, $allocations, $academicYearId);
                
                // If this pass added nothing, we are stuck. Stop.
                if ($result['allocated'] === 0) {
                    break;
                }

            } catch (\Exception $e) {
                // Log error but return what we have so far
                \Log::error("Timetable Gen Error Pass $i: " . $e->getMessage());
                break; 
            }
        }

        // 4. Phase 2: Gap Filling (Optional)
        $unresolvedConflicts = [];

        if ($allowOverAllocation) {
            // Get all academic slots
            $days = WeekDay::where('is_working_day', true)->orderBy('day_number')->get();
            $slots = TimeSlot::where('is_break', false)->where('is_assembly', false)->orderBy('slot_number')->get();
            
            foreach ($days as $day) {
                foreach ($slots as $slot) {
                    // Check if occupied
                    $exists = TimetableEntry::where('class_id', $classId)
                        ->where('week_day_id', $day->id)
                        ->where('time_slot_id', $slot->id)
                        ->exists();
                        
                    if ($exists) continue;
                    
                    // Try to fill with ANY valid allocation
                    // Shuffle to distribute extras randomly
                    $shuffledAllocations = $allocations->shuffle();
                    $filled = false;
                    
                    foreach ($shuffledAllocations as $alloc) {
                        // Check conflict ONLY
                        $conflict = $this->checkConflicts($classId, $alloc->teacher_id, $slot->id, $day->id, $academicYearId);
                        if (!$conflict) {
                             TimetableEntry::create([
                                'class_id' => $classId,
                                'subject_id' => $alloc->subject_id,
                                'teacher_id' => $alloc->teacher_id,
                                'time_slot_id' => $slot->id,
                                'week_day_id' => $day->id,
                                'academic_year_id' => $academicYearId
                            ]);
                            $filled = true;
                            break; // Slot filled, move to next
                        }
                    }

                    // If NO teacher was free for this empty slot, record it
                    if (!$filled) {
                        $startTime = \Carbon\Carbon::parse($slot->start_time)->format('H:i');
                        $endTime = \Carbon\Carbon::parse($slot->end_time)->format('H:i');
                        
                        $unresolvedConflicts[] = [
                            'day' => $day->name,
                            'time' => "{$startTime} - {$endTime}",
                            'reason' => "Resource Exhaustion: All allocated teachers are busy at this time."
                        ];
                    }
                }
            }
        }

        // 5. Generate Final Report (Based on actual DB state)
        $report = [];
        $totalAllocated = 0;
        
        // Re-query to get exact final counts
        $finalCounts = TimetableEntry::where('class_id', $classId)
            ->select('subject_id', DB::raw('count(*) as total'))
            ->groupBy('subject_id')
            ->pluck('total', 'subject_id');

        foreach ($allocations as $alloc) {
            $requested = $alloc->needed;
            $assigned = $finalCounts[$alloc->subject_id] ?? 0;
            $totalAllocated += $assigned;
            $missing = $requested - $assigned;
            
            $status = 'success';
            $reason = null;

            if ($assigned < $requested) {
                $status = 'partial';
                
                 $currentTeacherLoad = TimetableEntry::where('teacher_id', $alloc->teacher_id)->count();
                 if ($currentTeacherLoad >= 40) {
                     $reason = "Teacher reached max capacity (40/40).";
                 } else {
                     $reason = "Scheduling conflict (No matching free slots).";
                 }
            }

            $report[] = [
                'subject' => $alloc->subject->name,
                'teacher' => $alloc->teacher->full_name,
                'requested' => $requested,
                'assigned' => $assigned,
                'status' => $missing > 0 ? ($assigned > 0 ? 'partial' : 'failed') : 'success',
                'reason' => $reason
            ];
        }

        // 1. Calculate Totals from the Breakdown (The Source of Truth)
        $totalRequested = collect($report)->sum('requested');
        $totalAssignedStrict = collect($report)->sum('assigned'); // Only count what appears in the breakdown

        // 2. Calculate Percentage
        // If we are in over-allocation mode, max score is practically determined by coverage of slots vs capacity
        $score = ($totalRequested > 0) ? round(($totalAssignedStrict / $totalRequested) * 100) : 0;

        // 3. Determine Final Status (Force 'warning' if any item has missing slots)
        $hasMissingSlots = collect($report)->contains(function ($item) {
            return $item['assigned'] < $item['requested'];
        });

        // 4. Return the Response
        return [
            'success' => true,
            'results' => [
                'score' => $score, // Now this will be 97% or 98%, never 100% if a slot is missing
                'total_filled' => $totalAssignedStrict,
                'total_slots' => $totalRequested,
                'status' => $hasMissingSlots ? 'warning' : 'success', // Explicit status flag
                'breakdown' => $report,
                'unresolvedConflicts' => $unresolvedConflicts
            ]
        ];
    }

    /**
     * Helper to run a single generation pass.
     */
    private function runGenerationAttempt($classId, $allocations, $academicYearId)
    {
        $allocatedCount = 0;
        
        // Get Available Grid
        $days = WeekDay::where('is_working_day', true)->orderBy('day_number')->get();
        // Strict Filter: Academic Slots Only
        $slots = TimeSlot::where('is_break', false)
            ->where('is_assembly', false)
            ->orderBy('slot_number')
            ->get();

        // Shuffle Grid Positions (The Random Factor)
        $gridPositions = [];
        foreach ($days as $day) {
            foreach ($slots as $slot) {
                $gridPositions[] = ['day_id' => $day->id, 'slot_id' => $slot->id];
            }
        }
        shuffle($gridPositions); 

        // 1. Initialize Real-Time Slot Tracking from DB
        // We must know what is ALREADY assigned to respect limits across multiple passes
        $existingEntries = TimetableEntry::where('class_id', $classId)->get();
        
        $placementCounts = []; 
        foreach ($allocations as $alloc) {
            // Count how many slots this specific Subject+Teacher pair already has
            $currentCount = $existingEntries->where('subject_id', $alloc->subject_id)
                                            ->where('teacher_id', $alloc->teacher_id)
                                            ->count();
            $placementCounts[$alloc->id] = $currentCount;
        }

        foreach ($gridPositions as $pos) {
            $weekDayId = $pos['day_id'];
            $timeSlotId = $pos['slot_id'];
            
            // Check occupancy (Existing entries persist across retries if we don't clear? 
            // Note: The controller doesn't clear before calling this. 
            // Usually auto-generate works on empty slots. 
            // If user wants fresh, they clear first. We respect existing.)
            $occupied = TimetableEntry::where('class_id', $classId)
                ->where('time_slot_id', $timeSlotId)
                ->where('week_day_id', $weekDayId)
                ->exists();
                
            if ($occupied) continue;

            // Try to place subject (Iterating through SORTED allocations)
            foreach ($allocations as $allocation) {
                $limit = $allocation->needed; // Pre-calculated

                if ($placementCounts[$allocation->id] >= $limit) continue;

                $conflict = $this->checkConflicts(
                    $classId, 
                    $allocation->teacher_id, 
                    $timeSlotId, 
                    $weekDayId, 
                    $academicYearId
                );

                if (!$conflict) {
                    TimetableEntry::create([
                        'class_id' => $classId,
                        'subject_id' => $allocation->subject_id,
                        'teacher_id' => $allocation->teacher_id,
                        'time_slot_id' => $timeSlotId,
                        'week_day_id' => $weekDayId,
                        'academic_year_id' => $academicYearId
                    ]);

                    $placementCounts[$allocation->id]++;
                    $allocatedCount++;
                    break; // Move to next grid position once filled
                }
            }
        }

        return ['allocated' => $allocatedCount, 'details' => $placementCounts];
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
     * Get the timetable grid for a class.
     */
    public function getTimetableForClass(int $classId): array
    {
        $days = WeekDay::where('is_working_day', true)->orderBy('day_number')->get();
        $slots = TimeSlot::orderBy('slot_number')->get();
        
        $entries = TimetableEntry::where('class_id', $classId)
            ->with(['subject', 'teacher'])
            ->get();
        
        // Fetch allocations
        $allocations = ClassSubjectTeacher::where('class_id', $classId)
            ->with(['subject', 'teacher'])
            ->get();

        // 1. Enrich with Saved Period Counts
        $schoolClass = \App\Models\SchoolClass::with('grade.subjects')->find($classId);
        $gradeSubjects = $schoolClass ? $schoolClass->grade->subjects->keyBy('id') : collect();

        // 2. Calculate Teacher Workload (Optimization)
        $teacherIds = $allocations->pluck('teacher_id')->unique();
        $teacherLoads = TimetableEntry::whereIn('teacher_id', $teacherIds)
            ->select('teacher_id', DB::raw('count(*) as total'))
            ->groupBy('teacher_id')
            ->pluck('total', 'teacher_id');

        $allocations->transform(function ($alloc) use ($gradeSubjects, $teacherLoads) {
            $subject = $gradeSubjects->get($alloc->subject_id);
            $alloc->saved_periods = $subject ? $subject->pivot->periods_per_week : null;
            $alloc->teacher_total_load = $teacherLoads[$alloc->teacher_id] ?? 0;
            return $alloc;
        });

        // Map entries
        $mappedEntries = [];
        foreach ($entries as $entry) {
            $mappedEntries[$entry->week_day_id][$entry->time_slot_id] = [
                'id' => $entry->id,
                'subject_name' => optional($entry->subject)->name,
                'subject_color' => optional($entry->subject)->color,
                'teacher_name' => optional($entry->teacher)->full_name ?? '-', // Fixed: name -> full_name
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
            'allocations' => $allocations 
        ];
    }
}
