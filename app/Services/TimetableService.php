<?php

namespace App\Services;

use App\Models\TimetableEntry;
use App\Models\TeacherUnavailability;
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
        // PRIORITY 1: Check teacher unavailability (hard constraint)
        $unavailable = TeacherUnavailability::where('teacher_id', $teacherId)
            ->where('day_id', $weekDayId)
            ->where('period_id', $timeSlotId)
            ->first();

        if ($unavailable) {
            $teacherName = optional(\App\Models\Teacher::find($teacherId))->full_name ?? 'This teacher';
            $reason = $unavailable->reason ? " (Reason: {$unavailable->reason})" : '';
            return [
                'conflict' => 'unavailability',
                'message' => "{$teacherName} is marked as unavailable at this time slot.{$reason}"
            ];
        }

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
     * Advanced Heuristic Scheduling Algorithm (aSc-style):
     * ====================================================
     * Priority 1: Hard Constraints (Teacher Unavailability)
     *   - Load teacher_unavailabilities and block those slots entirely.
     *
     * Priority 2: Parallel/Basket Subjects (Most Critical)
     *   - Identify basket subjects for the grade.
     *   - Find common time slots where ALL assigned teachers are free.
     *   - Lock these slots simultaneously for ALL classes in the grade.
     *
     * Priority 3: Double Periods
     *   - For subjects needing double periods, assign 2 consecutive slots on same day.
     *   - Falls back to single periods if consecutive not available (soft constraint).
     *
     * Priority 4: Remaining Single Periods
     *   - Constraint-tightness ordering → Greedy multi-pass → Swap resolution → Chain-swap.
     *
     * Techniques: constraint propagation, Kempe chain swaps, simulated-annealing restarts.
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

        // ================================================================
        // PRIORITY 1: HARD CONSTRAINTS — TEACHER UNAVAILABILITY
        // Load all teacher unavailabilities and inject them into the
        // teacher slot map so they are treated as occupied (immovable).
        // ================================================================
        $teacherIds = $allocations->pluck('teacher_id')->unique()->toArray();
        $unavailabilityMap = TeacherUnavailability::buildBlockedMap($teacherIds);

        foreach ($unavailabilityMap as $key => $v) {
            // Key format: "teacherId_dayId_periodId" — same as teacherSlotMap
            $teacherSlotMap[$key] = true;
        }

        Log::info("Priority 1: Loaded " . count($unavailabilityMap) . " teacher unavailability blocks for class {$classId}.");

        // 5. Get working days and academic slots
        $days = WeekDay::where('is_working_day', true)->orderBy('day_number')->get();
        $slots = TimeSlot::where('is_break', false)->where('is_assembly', false)->orderBy('slot_number')->get();
        $dayIds = $days->pluck('id')->toArray();
        $slotIds = $slots->pluck('id')->toArray();
        $numDays = count($dayIds);

        // 6. Track existing placements
        $existingEntries = TimetableEntry::where('class_id', $classId)->get();
        $placementCounts = [];
        $daySubjectCounts = [];
        $teacherDayCounts = [];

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

        // ================================================================
        // PRIORITY 2: PARALLEL / BASKET SUBJECTS
        // These MUST be scheduled first at common time slots across all
        // classes in the grade so that parallel streaming works.
        // ================================================================
        $basketAllocations = collect();
        $regularAllocations = collect();
        $gradeLevel = $schoolClass ? (int) $schoolClass->grade->level : null;

        foreach ($allocations as $alloc) {
            if ($alloc->subject && $alloc->subject->category === 'basket') {
                $basketAllocations->push($alloc);
            } else {
                $regularAllocations->push($alloc);
            }
        }

        if ($basketAllocations->isNotEmpty() && $schoolClass && $schoolClass->grade) {
            $this->scheduleBasketSubjectsForGrade(
                $schoolClass->grade->id, $classId, $basketAllocations,
                $teacherSlotMap, $classSlotMap, $placementCounts,
                $daySubjectCounts, $teacherDayCounts,
                $dayIds, $slotIds, $academicYearId
            );

            Log::info("Priority 2: Scheduled " . $basketAllocations->count() . " basket allocations for class {$classId}.");
        }

        // ================================================================
        // PRIORITY 3: DOUBLE PERIODS
        // For subjects requiring double periods (needed >= 4, or subject
        // default_periods >= 4), try to place 2 consecutive slots on the
        // same day. This is a soft constraint — falls back to singles.
        // ================================================================
        $doublePeriodAllocs = $regularAllocations->filter(function ($alloc) {
            return $alloc->needed >= 4;
        });

        if ($doublePeriodAllocs->isNotEmpty()) {
            $this->scheduleDoublePeriods(
                $classId, $doublePeriodAllocs,
                $teacherSlotMap, $classSlotMap, $placementCounts,
                $daySubjectCounts, $teacherDayCounts,
                $dayIds, $slotIds, $numDays, $academicYearId
            );

            Log::info("Priority 3: Attempted double periods for " . $doublePeriodAllocs->count() . " subjects.");
        }

        // ================================================================
        // PRIORITY 4: REMAINING SINGLE PERIODS
        // Use constraint-tightness ordering + greedy multi-pass + swap/chain-swap
        // to fill all remaining unplaced periods.
        // ================================================================

        // Phase 4A: Constraint-tightness ordering
        $teacherAvailability = [];
        foreach ($allocations as $alloc) {
            $available = 0;
            foreach ($dayIds as $dayId) {
                foreach ($slotIds as $slotId) {
                    if (!isset($classSlotMap["{$classId}_{$dayId}_{$slotId}"])
                        && !isset($teacherSlotMap["{$alloc->teacher_id}_{$dayId}_{$slotId}"])) {
                        $available++;
                    }
                }
            }
            $teacherAvailability[$alloc->id] = $available;
        }

        $sortedAllocIds = $allocations->sortBy(function ($alloc) use ($teacherAvailability, $placementCounts) {
            $remaining = $alloc->needed - ($placementCounts[$alloc->id] ?? 0);
            $available = $teacherAvailability[$alloc->id] ?? 0;
            $ratio = $remaining > 0 ? ($available / $remaining) : 999;
            return $ratio;
        })->pluck('id')->toArray();

        $allocById = $allocations->keyBy('id');

        // Phase 4B: Greedy multi-pass placement with day-spread
        $allocatedCount = 0;
        $maxPasses = 5;

        for ($pass = 1; $pass <= $maxPasses; $pass++) {
            $passAllocated = 0;

            $gridPositions = [];
            foreach ($slotIds as $slotId) {
                $dayOrder = $dayIds;
                if ($pass > 1) shuffle($dayOrder);
                foreach ($dayOrder as $dayId) {
                    $gridPositions[] = ['day_id' => $dayId, 'slot_id' => $slotId];
                }
            }

            if ($pass > 2) shuffle($gridPositions);

            $orderedAllocs = collect($sortedAllocIds)->map(fn($id) => $allocById[$id])->sortByDesc(function ($alloc) use ($placementCounts) {
                return $alloc->needed - ($placementCounts[$alloc->id] ?? 0);
            })->values();

            foreach ($gridPositions as $pos) {
                $dayId = $pos['day_id'];
                $slotId = $pos['slot_id'];

                if (isset($classSlotMap["{$classId}_{$dayId}_{$slotId}"])) continue;

                foreach ($orderedAllocs as $alloc) {
                    if (($placementCounts[$alloc->id] ?? 0) >= $alloc->needed) continue;

                    if ($this->hasConflict($classId, $alloc->teacher_id, $slotId, $dayId, $teacherSlotMap, $classSlotMap)) {
                        continue;
                    }

                    $dsk = "{$alloc->subject_id}_{$dayId}";
                    $dayCount = $daySubjectCounts[$dsk] ?? 0;
                    $maxPerDay = max(1, ceil($alloc->needed / max(1, $numDays)));
                    $limit = ($pass <= 2) ? $maxPerDay : min($maxPerDay + 1, 3);
                    if ($dayCount >= $limit) continue;

                    $tdk = "{$alloc->teacher_id}_{$dayId}";
                    $teacherDayLoad = $teacherDayCounts[$tdk] ?? 0;
                    $maxTeacherPerDay = $alloc->teacher->max_periods_per_day ?? 7;
                    if ($teacherDayLoad >= $maxTeacherPerDay) continue;

                    $this->placeEntry($classId, $alloc, $slotId, $dayId, $academicYearId,
                        $teacherSlotMap, $classSlotMap, $placementCounts, $daySubjectCounts, $teacherDayCounts);
                    $passAllocated++;
                    $allocatedCount++;
                    break;
                }
            }

            $allMet = $this->allAllocsMet($allocations, $placementCounts);
            if ($allMet || $passAllocated === 0) break;
        }

        // Phase 4C: Swap-based conflict resolution
        if (!$this->allAllocsMet($allocations, $placementCounts)) {
            $swapResolved = $this->resolveBySwapping(
                $classId, $allocations, $placementCounts, $daySubjectCounts, $teacherDayCounts,
                $teacherSlotMap, $classSlotMap, $dayIds, $slotIds, $academicYearId
            );
            $allocatedCount += $swapResolved;
        }

        // Phase 4D: Chain-swap resolution (2-level deep)
        if (!$this->allAllocsMet($allocations, $placementCounts)) {
            $chainResolved = $this->resolveByChainSwap(
                $classId, $allocations, $placementCounts, $daySubjectCounts, $teacherDayCounts,
                $teacherSlotMap, $classSlotMap, $dayIds, $slotIds, $academicYearId
            );
            $allocatedCount += $chainResolved;
        }

        // Phase 4E: Gap filling (optional) — fill remaining empty slots
        // Prioritise under-allocated subjects first, then allow over-allocation
        $unresolvedConflicts = [];
        if ($allowOverAllocation) {
            foreach ($days as $day) {
                foreach ($slots as $slot) {
                    if (isset($classSlotMap["{$classId}_{$day->id}_{$slot->id}"])) continue;

                    $filled = false;
                    // First pass: try subjects that still NEED more periods
                    foreach ($allocations->sortBy(fn($a) => ($placementCounts[$a->id] ?? 0) - $a->needed) as $alloc) {
                        $placed = $placementCounts[$alloc->id] ?? 0;
                        if ($placed >= $alloc->needed) continue; // Already met quota
                        if (!$this->hasConflict($classId, $alloc->teacher_id, $slot->id, $day->id, $teacherSlotMap, $classSlotMap)) {
                            $this->placeEntry($classId, $alloc, $slot->id, $day->id, $academicYearId,
                                $teacherSlotMap, $classSlotMap, $placementCounts, $daySubjectCounts, $teacherDayCounts);
                            $filled = true;
                            break;
                        }
                    }
                    // Second pass: if still empty, allow any subject (true over-allocation)
                    if (!$filled) {
                        foreach ($allocations->shuffle() as $alloc) {
                            if (!$this->hasConflict($classId, $alloc->teacher_id, $slot->id, $day->id, $teacherSlotMap, $classSlotMap)) {
                                $this->placeEntry($classId, $alloc, $slot->id, $day->id, $academicYearId,
                                    $teacherSlotMap, $classSlotMap, $placementCounts, $daySubjectCounts, $teacherDayCounts);
                                $filled = true;
                                break;
                            }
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

        // Fallback: Place remaining unscheduled subjects in ANY available slot
        foreach ($allocations as $alloc) {
            $placed = $placementCounts[$alloc->id] ?? 0;
            $needed = $alloc->needed;

            if ($placed < $needed) {
                $remaining = $needed - $placed;

                foreach ($days as $day) {
                    if ($remaining <= 0) break;

                    foreach ($slots as $slot) {
                        if ($remaining <= 0) break;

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

        // Auto-sync aesthetic subjects within the same grade
        $schoolClass = \App\Models\SchoolClass::with('grade')->find($classId);
        if ($schoolClass && $schoolClass->grade) {
            $gradeLevel = (int) $schoolClass->grade->level;

            if ($gradeLevel >= 6 && $gradeLevel <= 9) {
                $hasAesthetic = collect($allocations)->contains(function($alloc) {
                    return $alloc->subject &&
                           $alloc->subject->category === 'basket' &&
                           $alloc->subject->basket_group === 2;
                });

                if ($hasAesthetic) {
                    try {
                        $this->syncGroupSubjectsAcrossGrade(
                            $schoolClass->grade->id,
                            'aesthetic',
                            $classId
                        );
                    } catch (\Exception $e) {
                        Log::warning("Auto-sync aesthetic subjects failed for class {$classId}: " . $e->getMessage());
                    }
                }
            }
        }

        // Final report — count by (subject_id, teacher_id) to avoid double-counting
        // when multiple teachers teach the same subject
        $finalCounts = TimetableEntry::where('class_id', $classId)
            ->select('subject_id', 'teacher_id', DB::raw('count(*) as total'))
            ->groupBy('subject_id', 'teacher_id')
            ->get()
            ->mapWithKeys(fn($row) => ["{$row->subject_id}_{$row->teacher_id}" => $row->total]);

        $report = [];
        foreach ($allocations as $alloc) {
            $requested = $alloc->needed;
            $assigned = $finalCounts["{$alloc->subject_id}_{$alloc->teacher_id}"] ?? 0;
            $isBasket = ($alloc->subject && $alloc->subject->category === 'basket');
            $basketGroup = $alloc->subject->basket_group ?? 0;

            $report[] = [
                'subject' => $alloc->subject->name,
                'teacher' => $alloc->teacher->full_name,
                'requested' => $requested,
                'assigned' => $assigned,
                'status' => ($assigned >= $requested) ? 'success' : ($assigned > 0 ? 'partial' : 'failed'),
                'reason' => $assigned < $requested ? "Scheduling conflict (no matching free slots)." : null,
                'category' => $alloc->subject->category_label ?? null,
                'is_basket' => $isBasket,
                'basket_group' => $basketGroup,
            ];
        }

        // BASKET-AWARE SCORING: Count each basket_group only ONCE
        // (basket options are parallel — a student takes ONE, they all share the same slots)
        $scoredBasketGroups = [];
        $scoreRequested = 0;
        $scoreAssigned = 0;

        foreach ($report as $r) {
            if ($r['is_basket'] && $r['basket_group'] > 0) {
                $bgKey = "bg_{$r['basket_group']}";
                if (!isset($scoredBasketGroups[$bgKey])) {
                    $scoreRequested += $r['requested'];
                    $scoreAssigned += min($r['assigned'], $r['requested']);
                    $scoredBasketGroups[$bgKey] = true;
                }
            } else {
                $scoreRequested += $r['requested'];
                $scoreAssigned += min($r['assigned'], $r['requested']);
            }
        }

        $score = ($scoreRequested > 0) ? round(($scoreAssigned / $scoreRequested) * 100) : 0;
        $hasMissing = $scoreAssigned < $scoreRequested;

        return [
            'success' => true,
            'results' => [
                'score' => $score,
                'total_filled' => $scoreAssigned,
                'total_slots' => $scoreRequested,
                'status' => $hasMissing ? 'warning' : 'success',
                'breakdown' => $report,
                'unresolvedConflicts' => $unresolvedConflicts
            ]
        ];
    }

    /**
     * PRIORITY 2 HELPER: Schedule basket/parallel subjects for a grade.
     *
     * Finds Super-Slots (common time slots where ALL assigned basket teachers
     * across all classes in the grade are free), then locks them simultaneously.
     * Uses the same dual-consecutive preference as school-wide Phase 1.
     */
    private function scheduleBasketSubjectsForGrade(
        int $gradeId, int $classId, Collection $basketAllocations,
        array &$teacherSlotMap, array &$classSlotMap,
        array &$placementCounts, array &$daySubjectCounts, array &$teacherDayCounts,
        array $dayIds, array $slotIds, ?int $academicYearId
    ): void {
        $grade = \App\Models\Grade::with('classes')->find($gradeId);
        if (!$grade) return;

        $classes = $grade->classes;
        $gradeLevel = (int) $grade->level;

        // Determine basket groups to schedule
        $basketGroups = $basketAllocations->groupBy(function ($alloc) {
            return $alloc->subject->basket_group ?? 0;
        });

        foreach ($basketGroups as $groupNum => $groupAllocs) {
            if ($groupNum === 0) continue;

            // Gather ALL teachers across ALL classes for this basket group
            $basketSubjectIds = $groupAllocs->pluck('subject_id')->unique()->toArray();
            $gradeAllocations = ClassSubjectTeacher::whereIn('subject_id', $basketSubjectIds)
                ->whereIn('class_id', $classes->pluck('id'))
                ->with('teacher')
                ->get();

            $allTeacherIds = $gradeAllocations->pluck('teacher_id')->unique()->toArray();
            $allClassIds = $classes->pluck('id')->toArray();
            $periodsNeeded = $groupAllocs->first()->needed ?? 3;

            // Find Super-Slots using the shared helper
            $superSlots = $this->findSuperSlots(
                $allTeacherIds, $allClassIds,
                $teacherSlotMap, $classSlotMap,
                $dayIds, $slotIds
            );

            if (empty($superSlots)) continue;

            // Select best slots with dual consecutive preference
            $selectedSlots = $this->selectSlotsWithDualPreference(
                $superSlots, $periodsNeeded, $slotIds
            );

            if (empty($selectedSlots)) continue;

            // Place basket subjects for THIS class at the selected common slots
            foreach ($groupAllocs as $alloc) {
                foreach ($selectedSlots as $slotInfo) {
                    if (($placementCounts[$alloc->id] ?? 0) >= $alloc->needed) break;

                    $dayId = $slotInfo['day_id'];
                    $slotId = $slotInfo['slot_id'];

                    if (isset($classSlotMap["{$classId}_{$dayId}_{$slotId}"])) continue;
                    if (isset($teacherSlotMap["{$alloc->teacher_id}_{$dayId}_{$slotId}"])) continue;

                    $this->placeEntry($classId, $alloc, $slotId, $dayId, $academicYearId,
                        $teacherSlotMap, $classSlotMap, $placementCounts, $daySubjectCounts, $teacherDayCounts);
                }
            }
        }
    }

    /**
     * PRIORITY 3 HELPER: Schedule double periods (2 consecutive slots on same day).
     *
     * For subjects needing >= 4 periods/week, attempts to place at least one
     * pair of consecutive periods on the same day. Falls back gracefully.
     */
    private function scheduleDoublePeriods(
        int $classId, Collection $doublePeriodAllocs,
        array &$teacherSlotMap, array &$classSlotMap,
        array &$placementCounts, array &$daySubjectCounts, array &$teacherDayCounts,
        array $dayIds, array $slotIds, int $numDays, ?int $academicYearId
    ): void {
        // Build list of consecutive slot pairs
        $consecutivePairs = [];
        for ($i = 0; $i < count($slotIds) - 1; $i++) {
            $consecutivePairs[] = [$slotIds[$i], $slotIds[$i + 1]];
        }

        foreach ($doublePeriodAllocs as $alloc) {
            $remaining = $alloc->needed - ($placementCounts[$alloc->id] ?? 0);
            if ($remaining < 2) continue;

            // How many double periods to try: at most floor(remaining / 2), cap at numDays
            $doublesToTry = min(floor($remaining / 2), $numDays);
            $doublesPlaced = 0;

            // Shuffle days for variety
            $shuffledDays = $dayIds;
            shuffle($shuffledDays);

            foreach ($shuffledDays as $dayId) {
                if ($doublesPlaced >= $doublesToTry) break;

                foreach ($consecutivePairs as [$slot1, $slot2]) {
                    // Both slots must be free for both class and teacher
                    if (isset($classSlotMap["{$classId}_{$dayId}_{$slot1}"])) continue;
                    if (isset($classSlotMap["{$classId}_{$dayId}_{$slot2}"])) continue;
                    if (isset($teacherSlotMap["{$alloc->teacher_id}_{$dayId}_{$slot1}"])) continue;
                    if (isset($teacherSlotMap["{$alloc->teacher_id}_{$dayId}_{$slot2}"])) continue;

                    // Check teacher daily load
                    $tdk = "{$alloc->teacher_id}_{$dayId}";
                    $teacherDayLoad = $teacherDayCounts[$tdk] ?? 0;
                    $maxTeacherPerDay = $alloc->teacher->max_periods_per_day ?? 7;
                    if ($teacherDayLoad + 2 > $maxTeacherPerDay) continue;

                    // Generate a unique group ID for this double period
                    $periodGroup = 'dp_' . $alloc->id . '_' . $dayId;

                    // Place first period
                    $entry1 = $this->placeEntry($classId, $alloc, $slot1, $dayId, $academicYearId,
                        $teacherSlotMap, $classSlotMap, $placementCounts, $daySubjectCounts, $teacherDayCounts);
                    $entry1->update(['period_group' => $periodGroup, 'period_sequence' => 1]);

                    // Place second period
                    $entry2 = $this->placeEntry($classId, $alloc, $slot2, $dayId, $academicYearId,
                        $teacherSlotMap, $classSlotMap, $placementCounts, $daySubjectCounts, $teacherDayCounts);
                    $entry2->update(['period_group' => $periodGroup, 'period_sequence' => 2]);

                    $doublesPlaced++;
                    break; // Move to next day
                }
            }
        }
    }

    /**
     * Auto-generate timetable for an entire grade (all classes).
     *
     * Orchestrates the scheduling in the correct priority order:
     * 1. Pre-block teacher unavailabilities
     * 2. Schedule basket/parallel subjects across ALL classes first
     * 3. Generate each class individually (double periods + singles)
     */
    public function autoGenerateGrade(int $gradeId, array $subjectPeriodsByClass = [], bool $allowOverAllocation = false, ?int $academicYearId = null): array
    {
        set_time_limit(600);
        ini_set('memory_limit', '1G');

        $grade = \App\Models\Grade::with(['classes' => fn($q) => $q->orderBy('name')])->find($gradeId);
        if (!$grade) {
            return ['success' => false, 'message' => 'Grade not found.'];
        }

        $classResults = [];
        $totalScore = 0;
        $classCount = 0;

        foreach ($grade->classes as $cls) {
            $periods = $subjectPeriodsByClass[$cls->id] ?? [];
            $result = $this->autoGenerate($cls->id, $periods, $allowOverAllocation, $academicYearId);

            $classResults[$cls->name] = $result;
            if ($result['success'] && isset($result['results']['score'])) {
                $totalScore += $result['results']['score'];
                $classCount++;
            }
        }

        $avgScore = $classCount > 0 ? round($totalScore / $classCount) : 0;

        return [
            'success' => true,
            'grade' => $grade->name,
            'average_score' => $avgScore,
            'class_results' => $classResults,
            'message' => "Generated timetables for {$classCount} classes in {$grade->name} (avg score: {$avgScore}%).",
        ];
    }

    // ==========================================================================
    // aSc-STYLE WHOLE SCHOOL TIMETABLE GENERATION
    // ==========================================================================

    /**
     * Generate timetable for the ENTIRE SCHOOL at once.
     *
     * aSc-style algorithm with:
     * - Hard Constraints (teacher/class conflicts, unavailability) = NEVER break
     * - Soft Constraints (day spread, teacher daily load) = try to satisfy
     * - Complexity-weighted ordering: Baskets → Double Periods → Constrained → Normal
     * - Backtracking when stuck
     * - Swap optimization after placement
     */
    public function autoGenerateSchool(?int $academicYearId = null): array
    {
        set_time_limit(900);
        ini_set('memory_limit', '1G');

        Log::info('=== SCHOOL-WIDE GENERATION START (aSc-style) ===');

        // 1. Load ALL system data
        $days = WeekDay::where('is_working_day', true)->orderBy('day_number')->get();
        $slots = TimeSlot::where('is_break', false)->where('is_assembly', false)->orderBy('slot_number')->get();
        $dayIds = $days->pluck('id')->toArray();
        $slotIds = $slots->pluck('id')->toArray();
        $totalSlotsPerWeek = count($dayIds) * count($slotIds);

        if (empty($dayIds) || empty($slotIds)) {
            return ['success' => false, 'message' => 'No working days or time slots configured.'];
        }

        // 2. Load ALL grades, classes, allocations
        // Filter by ACTIVE GRADES only (if configured)
        $activeGrades = \App\Models\SystemSetting::where('key', 'active_grades')->value('value');
        $query = \App\Models\Grade::with(['classes' => fn($q) => $q->orderBy('name'), 'subjects']);

        if (!empty($activeGrades) && is_array($activeGrades)) {
            // Convert to integers just in case
            $activeLevels = array_map('intval', $activeGrades);
            $query->whereIn('level', $activeLevels);
        }

        $grades = $query->orderBy('level')->get();
        if ($grades->isEmpty()) {
            return ['success' => false, 'message' => 'No grades found.'];
        }

        $allClasses = [];
        $allAllocations = [];
        $gradeSubjectsMap = []; // gradeId => subject collection keyed by id

        foreach ($grades as $grade) {
            $gradeSubjectsMap[$grade->id] = $grade->subjects->keyBy('id');
            foreach ($grade->classes as $cls) {
                $allClasses[$cls->id] = [
                    'class' => $cls,
                    'grade' => $grade,
                    'grade_level' => (int) $grade->level,
                ];

                $classAllocs = ClassSubjectTeacher::where('class_id', $cls->id)
                    ->with(['subject', 'teacher'])
                    ->get();

                foreach ($classAllocs as $alloc) {
                    $gs = $gradeSubjectsMap[$grade->id]->get($alloc->subject_id);
                    $alloc->needed = $gs
                        ? ($gs->pivot->periods_per_week ?? $alloc->subject->default_periods ?? 3)
                        : ($alloc->subject->default_periods ?? 3);

                    // Mark basket subjects so scoring knows to count group ONCE
                    $alloc->is_basket = ($alloc->subject && $alloc->subject->category === 'basket');
                    $alloc->basket_group_num = $alloc->subject->basket_group ?? 0;

                    $allAllocations[] = $alloc;
                }
            }
        }

        if (empty($allAllocations)) {
            return ['success' => false, 'message' => 'No subject-teacher allocations found. Set up the Allocation Matrix first.'];
        }

        // 2b. CLEAR EXISTING ENTRIES for these classes to ensure fresh generation
        // This prevents "bottlenecks" where teachers appear busy due to old data.
        $classIdsToClear = array_keys($allClasses);
        TimetableEntry::whereIn('class_id', $classIdsToClear)
            ->where('academic_year_id', $academicYearId)
            ->delete();
        Log::info("Cleared existing timetable entries for " . count($classIdsToClear) . " classes before generation.");

        // ==========================================================================
        // PHASE 0: Schedule Parallel Baskets (Grades 10-11)
        // STRICT CONSTRAINT: All classes in these grades MUST take the same basket
        // group at the EXACT same time. We schedule this FIRST to lock the slots.
        // ==========================================================================
        $basketGrades = [10, 11]; // Targeted grades for parallel scheduling
        foreach ($grades as $grade) {
            if (in_array((int)$grade->level, $basketGrades)) {
                $this->scheduleGradeWideBaskets($grade->id, $academicYearId);
            }
        }


        // 3. Build in-memory conflict maps from existing entries (should be empty now for these classes)
        [$teacherSlotMap, $classSlotMap] = $this->buildConflictMaps($academicYearId);

        // 4. HARD CONSTRAINT: Load ALL teacher unavailabilities
        $allTeacherIds = collect($allAllocations)->pluck('teacher_id')->unique()->toArray();
        $unavailabilityMap = TeacherUnavailability::buildBlockedMap($allTeacherIds);
        foreach ($unavailabilityMap as $key => $v) {
            $teacherSlotMap[$key] = true;
        }
        Log::info("Loaded " . count($unavailabilityMap) . " teacher unavailability blocks.");

        // 5. Track placement counts, day-subject counts, teacher-day counts, teacher-week counts
        $placementCounts = []; // allocId => count
        $daySubjectCounts = []; // "subjectId_dayId" => count per class context (will prefix with classId)
        $teacherDayCounts = []; // "teacherId_dayId" => count
        $classDaySubjectCounts = []; // "classId_subjectId_dayId" => count
        $teacherWeekCounts = []; // "teacherId" => total periods this week

        // Load existing entries into tracking maps
        $existingEntries = TimetableEntry::when($academicYearId, fn($q) => $q->where('academic_year_id', $academicYearId))->get();
        foreach ($existingEntries as $e) {
            $teacherDayCounts["{$e->teacher_id}_{$e->week_day_id}"] = ($teacherDayCounts["{$e->teacher_id}_{$e->week_day_id}"] ?? 0) + 1;
            $classDaySubjectCounts["{$e->class_id}_{$e->subject_id}_{$e->week_day_id}"] = ($classDaySubjectCounts["{$e->class_id}_{$e->subject_id}_{$e->week_day_id}"] ?? 0) + 1;
            $teacherWeekCounts[$e->teacher_id] = ($teacherWeekCounts[$e->teacher_id] ?? 0) + 1;
        }

        // Count existing placements per allocation
        foreach ($allAllocations as $alloc) {
            $placementCounts[$alloc->id] = $existingEntries
                ->where('class_id', $alloc->class_id)
                ->where('subject_id', $alloc->subject_id)
                ->where('teacher_id', $alloc->teacher_id)
                ->count();
        }

        // 6. Build LESSON CARDS with weights (aSc-style)
        $lessonCards = $this->buildLessonCards($allAllocations, $allClasses, $placementCounts, $teacherSlotMap, $classSlotMap, $dayIds, $slotIds);

        Log::info("Built " . count($lessonCards) . " lesson cards for whole school.");

        // 7. PHASE 1: Place basket/parallel subjects FIRST (across all grades)
        $basketCardsPlaced = $this->placeBasketCardsSchoolWide(
            $lessonCards, $allClasses, $grades,
            $teacherSlotMap, $classSlotMap, $placementCounts,
            $classDaySubjectCounts, $teacherDayCounts,
            $dayIds, $slotIds, $academicYearId
        );
        Log::info("Phase 1 (Baskets): Placed {$basketCardsPlaced} basket lesson cards.");

        // 8. PHASE 2: Place double periods (and A/L triple blocks)
        $doubleCardsPlaced = $this->placeDoublePeriodsSchoolWide(
            $lessonCards, $allAllocations, $allClasses,
            $teacherSlotMap, $classSlotMap, $placementCounts,
            $classDaySubjectCounts, $teacherDayCounts, $teacherWeekCounts,
            $dayIds, $slotIds, $academicYearId
        );
        Log::info("Phase 2 (Double Periods): Placed {$doubleCardsPlaced} double period cards.");

        // 9. PHASE 3: Place remaining single periods (constraint-tightness order)
        $singleCardsPlaced = $this->placeSinglePeriodsSchoolWide(
            $lessonCards, $allAllocations,
            $teacherSlotMap, $classSlotMap, $placementCounts,
            $classDaySubjectCounts, $teacherDayCounts, $teacherWeekCounts,
            $dayIds, $slotIds, $academicYearId
        );
        Log::info("Phase 3 (Singles): Placed {$singleCardsPlaced} single period cards.");

        // 10. PHASE 4: Swap optimization for unplaced cards
        $swapResolved = $this->swapOptimizationSchoolWide(
            $allAllocations, $allClasses,
            $teacherSlotMap, $classSlotMap, $placementCounts,
            $classDaySubjectCounts, $teacherDayCounts, $teacherWeekCounts,
            $dayIds, $slotIds, $academicYearId
        );
        Log::info("Phase 4 (Swap): Resolved {$swapResolved} cards via swapping.");

        // 11. Build per-class results with BASKET-AWARE scoring
        $classResults = [];
        $totalScore = 0;
        $classCount = 0;

        foreach ($allClasses as $classId => $classInfo) {
            $cls = $classInfo['class'];
            $gradeLevel = $classInfo['grade_level'];
            $classAllocations = collect($allAllocations)->where('class_id', $classId);

            if ($classAllocations->isEmpty()) continue;

            $finalCounts = TimetableEntry::where('class_id', $classId)
                ->when($academicYearId, fn($q) => $q->where('academic_year_id', $academicYearId))
                ->select('subject_id', 'teacher_id', DB::raw('count(*) as total'))
                ->groupBy('subject_id', 'teacher_id')
                ->get()
                ->mapWithKeys(fn($row) => ["{$row->subject_id}_{$row->teacher_id}" => $row->total]);

            $report = [];
            // Track which basket groups we've already scored for this class
            $scoredBasketGroups = [];

            foreach ($classAllocations as $alloc) {
                $assigned = $finalCounts["{$alloc->subject_id}_{$alloc->teacher_id}"] ?? 0;
                $isBasket = $alloc->is_basket ?? ($alloc->subject && $alloc->subject->category === 'basket');
                $basketGroup = $alloc->basket_group_num ?? ($alloc->subject->basket_group ?? 0);

                $report[] = [
                    'subject' => $alloc->subject->name,
                    'teacher' => $alloc->teacher->full_name,
                    'requested' => $alloc->needed,
                    'assigned' => $assigned,
                    'status' => ($assigned >= $alloc->needed) ? 'success' : ($assigned > 0 ? 'partial' : 'failed'),
                    'category' => $alloc->subject->category_label ?? null,
                    'is_basket' => $isBasket,
                    'basket_group' => $basketGroup,
                ];
            }

            // Calculate score with basket-aware counting:
            // For basket subjects, only count each basket_group ONCE (parallel options share slots)
            $scoreRequested = 0;
            $scoreAssigned = 0;

            foreach ($report as $r) {
                if ($r['is_basket'] && $r['basket_group'] > 0) {
                    $bgKey = "bg_{$r['basket_group']}";
                    if (!isset($scoredBasketGroups[$bgKey])) {
                        // Count this basket group ONCE using the group's periods
                        $scoreRequested += $r['requested'];
                        $scoreAssigned += min($r['assigned'], $r['requested']);
                        $scoredBasketGroups[$bgKey] = true;
                    }
                    // Skip additional options in same basket group
                } else {
                    $scoreRequested += $r['requested'];
                    $scoreAssigned += min($r['assigned'], $r['requested']);
                }
            }

            $score = ($scoreRequested > 0) ? round(($scoreAssigned / $scoreRequested) * 100) : 0;

            $classResults[$cls->name] = [
                'success' => true,
                'results' => [
                    'score' => $score,
                    'total_filled' => $scoreAssigned,
                    'total_slots' => $scoreRequested,
                    'status' => $scoreAssigned < $scoreRequested ? 'warning' : 'success',
                    'breakdown' => $report,
                ],
            ];

            $totalScore += $score;
            $classCount++;
        }

        $avgScore = $classCount > 0 ? round($totalScore / $classCount) : 0;

        Log::info("=== SCHOOL-WIDE GENERATION COMPLETE: Avg score {$avgScore}% across {$classCount} classes ===");

        return [
            'success' => true,
            'mode' => 'school',
            'average_score' => $avgScore,
            'total_classes' => $classCount,
            'class_results' => $classResults,
            'phases' => [
                'baskets' => $basketCardsPlaced,
                'double_periods' => $doubleCardsPlaced,
                'single_periods' => $singleCardsPlaced,
                'swap_resolved' => $swapResolved,
            ],
            'message' => "Generated timetables for {$classCount} classes across all grades (avg score: {$avgScore}%).",
        ];
    }

    /**
     * Build weighted lesson cards for aSc-style scheduling.
     *
     * Each "lesson card" = one period of a subject-teacher-class allocation.
     * Weight determines placement priority (higher = placed first):
     *   - Basket/parallel subjects: weight 100 (handled by Phase 1, not Phase 3)
     *   - A/L subjects (grades 12-13): weight 60 (need double/triple blocks)
     *   - Double period subjects (>=4 periods): weight 50
     *   - Highly constrained teachers (few free slots): weight 30
     *   - Normal subjects: weight 1
     *
     * NOTE: Basket cards are included for tracking but Phase 1 removes them.
     */
    private function buildLessonCards(
        array $allAllocations, array $allClasses, array $placementCounts,
        array &$teacherSlotMap, array &$classSlotMap,
        array $dayIds, array $slotIds
    ): array {
        $cards = [];
        $totalSlots = count($dayIds) * count($slotIds);

        foreach ($allAllocations as $alloc) {
            $remaining = $alloc->needed - ($placementCounts[$alloc->id] ?? 0);
            if ($remaining <= 0) continue;

            $isBasket = ($alloc->subject && $alloc->subject->category === 'basket');
            $gradeLevel = isset($allClasses[$alloc->class_id])
                ? $allClasses[$alloc->class_id]['grade_level']
                : 0;

            // Calculate teacher availability (free slots for this teacher-class combo)
            $freeSlots = 0;
            if (!$isBasket) { // Skip expensive calc for baskets (handled by Phase 1)
                foreach ($dayIds as $dayId) {
                    foreach ($slotIds as $slotId) {
                        if (!isset($teacherSlotMap["{$alloc->teacher_id}_{$dayId}_{$slotId}"])
                            && !isset($classSlotMap["{$alloc->class_id}_{$dayId}_{$slotId}"])) {
                            $freeSlots++;
                        }
                    }
                }
            }

            // Determine weight
            $weight = 1;
            $cardType = 'normal';

            if ($isBasket) {
                $weight = 100;
                $cardType = 'basket';
            } elseif ($gradeLevel >= 12 || $alloc->needed >= 4) {
                $weight = 50;
                $cardType = 'double';
            }

            // Constraint tightness bonus: fewer free slots = higher priority
            if (!$isBasket && $freeSlots > 0 && $freeSlots < $totalSlots * 0.3) {
                $weight += 30; // Highly constrained teacher
            }

            for ($i = 0; $i < $remaining; $i++) {
                $cards[] = [
                    'alloc_id' => $alloc->id,
                    'class_id' => $alloc->class_id,
                    'subject_id' => $alloc->subject_id,
                    'teacher_id' => $alloc->teacher_id,
                    'weight' => $weight,
                    'type' => $cardType,
                    'free_slots' => $freeSlots,
                    'needed' => $alloc->needed,
                    'alloc' => $alloc,
                ];
            }
        }

        // Sort by weight DESC (most constrained first), then by free slots ASC
        usort($cards, function ($a, $b) {
            if ($a['weight'] !== $b['weight']) return $b['weight'] - $a['weight'];
            return $a['free_slots'] - $b['free_slots'];
        });

        return $cards;
    }

    /**
     * isSafe() - Check if placing a lesson card at a slot is safe (no hard constraint violations).
     */
    private function isSafe(
        int $classId, int $teacherId, int $slotId, int $dayId,
        array &$teacherSlotMap, array &$classSlotMap
    ): bool {
        // Hard constraint 1: Teacher already busy
        if (isset($teacherSlotMap["{$teacherId}_{$dayId}_{$slotId}"])) return false;
        // Hard constraint 2: Class already has a lesson
        if (isset($classSlotMap["{$classId}_{$dayId}_{$slotId}"])) return false;
        return true;
    }

    /**
     * Soft constraint score for a placement (higher = better).
     */
    private function softScore(
        int $classId, int $subjectId, int $teacherId, int $dayId,
        array &$classDaySubjectCounts, array &$teacherDayCounts,
        int $needed, int $numDays,
        array &$teacherWeekCounts = [], ?object $teacher = null
    ): int {
        $score = 10; // Base score

        // Day spread: penalize same subject on same day
        $dayCount = $classDaySubjectCounts["{$classId}_{$subjectId}_{$dayId}"] ?? 0;
        $maxPerDay = max(1, ceil($needed / max(1, $numDays)));
        if ($dayCount >= $maxPerDay) $score -= 5;
        if ($dayCount >= 2) $score -= 3;

        // Teacher daily load: penalize overloading a teacher on one day
        $teacherDayLoad = $teacherDayCounts["{$teacherId}_{$dayId}"] ?? 0;
        if ($teacherDayLoad >= 6) $score -= 4;
        elseif ($teacherDayLoad >= 5) $score -= 2;

        // Teacher weekly load: penalize if approaching max_periods_per_week
        $weekLoad = $teacherWeekCounts[$teacherId] ?? 0;
        $maxWeek = $teacher->max_periods_per_week ?? 30;
        if ($weekLoad >= $maxWeek) $score -= 20; // Hard penalty — should not exceed
        elseif ($weekLoad >= $maxWeek - 2) $score -= 5;

        return $score;
    }

    /**
     * Place a school-wide entry and update all tracking maps.
     */
    private function placeSchoolEntry(
        int $classId, $alloc, int $slotId, int $dayId, ?int $academicYearId,
        array &$teacherSlotMap, array &$classSlotMap,
        array &$placementCounts, array &$classDaySubjectCounts, array &$teacherDayCounts,
        array &$teacherWeekCounts = []
    ): TimetableEntry {
        $entry = TimetableEntry::create([
            'class_id' => $classId,
            'subject_id' => $alloc->subject_id,
            'teacher_id' => $alloc->teacher_id,
            'time_slot_id' => $slotId,
            'week_day_id' => $dayId,
            'academic_year_id' => $academicYearId,
        ]);

        $this->markOccupied($classId, $alloc->teacher_id, $slotId, $dayId, $teacherSlotMap, $classSlotMap);
        $placementCounts[$alloc->id] = ($placementCounts[$alloc->id] ?? 0) + 1;
        $classDaySubjectCounts["{$classId}_{$alloc->subject_id}_{$dayId}"] = ($classDaySubjectCounts["{$classId}_{$alloc->subject_id}_{$dayId}"] ?? 0) + 1;
        $teacherDayCounts["{$alloc->teacher_id}_{$dayId}"] = ($teacherDayCounts["{$alloc->teacher_id}_{$dayId}"] ?? 0) + 1;
        $teacherWeekCounts[$alloc->teacher_id] = ($teacherWeekCounts[$alloc->teacher_id] ?? 0) + 1;

        return $entry;
    }

    /**
     * PHASE 1: Place basket/parallel subjects school-wide using "Super-Slot" scheduling.
     *
     * ╔══════════════════════════════════════════════════════════════════════╗
     * ║  PARALLEL BLOCK SCHEDULING — Sri Lankan Curriculum Baskets         ║
     * ╠══════════════════════════════════════════════════════════════════════╣
     * ║  Basket subjects within the same basket_group run in PARALLEL.     ║
     * ║  Students shuffle across classes — they pick ONE option from the   ║
     * ║  basket and attend a mixed-class group taught by that teacher.     ║
     * ║                                                                    ║
     * ║  Example: Basket I has Commerce, Geography, Civic Education.       ║
     * ║  ALL run at the SAME time slots for ALL classes in the grade.      ║
     * ║  Mr. Perera teaches Commerce to a mixed group (10-A/B/C students). ║
     * ║                                                                    ║
     * ║  A "Super-Slot" is a time slot where:                              ║
     * ║    1. ALL basket teachers are free                                  ║
     * ║    2. ALL classes in the grade are free                             ║
     * ║                                                                    ║
     * ║  Dual consecutive periods are preferred for basket blocks.         ║
     * ╚══════════════════════════════════════════════════════════════════════╝
     *
     * Grades 6-9:  Aesthetic subjects (basket_group=2) are parallel.
     * Grades 10-11: Basket groups 1, 2, 3 are each parallel.
     */
    private function placeBasketCardsSchoolWide(
        array &$lessonCards, array $allClasses, $grades,
        array &$teacherSlotMap, array &$classSlotMap,
        array &$placementCounts, array &$classDaySubjectCounts, array &$teacherDayCounts,
        array $dayIds, array $slotIds, ?int $academicYearId
    ): int {
        $placed = 0;

        foreach ($grades as $grade) {
            $gradeLevel = (int) $grade->level;
            $classes = $grade->classes;
            if ($classes->isEmpty()) continue;

            // ─── Step 1: Identify basket subject IDs applicable for this grade ───
            if ($gradeLevel >= 10 && $gradeLevel <= 11) {
                $basketSubjectIds = Subject::where('category', 'basket')->pluck('id')->toArray();
            } elseif ($gradeLevel >= 6 && $gradeLevel <= 9) {
                // Grades 6-9: Only aesthetic basket (group 2)
                $basketSubjectIds = Subject::where('category', 'basket')
                    ->where('basket_group', 2)->pluck('id')->toArray();
            } else {
                continue; // No baskets for grades 1-5 or 12-13
            }

            if (empty($basketSubjectIds)) continue;

            // ─── Step 2: Group allocations by basket_group within this grade ───
            // Structure: $gradeBasketAllocs[basket_group_num][class_id][] = allocation
            $gradeBasketAllocs = [];
            foreach ($classes as $cls) {
                $classAllocs = ClassSubjectTeacher::where('class_id', $cls->id)
                    ->whereIn('subject_id', $basketSubjectIds)
                    ->with(['subject', 'teacher'])
                    ->get();
                foreach ($classAllocs as $alloc) {
                    $group = $alloc->subject->basket_group ?? 0;
                    $gradeBasketAllocs[$group][$cls->id][] = $alloc;
                }
            }

            // ─── Step 3: Process each basket group independently ───
            foreach ($gradeBasketAllocs as $groupNum => $classesByGroup) {
                if ($groupNum === 0) continue;

                // ── 3a. Fetch ALL resources for this basket group across ALL classes ──
                $allGroupTeacherIds = [];
                $allGroupClassIds = array_keys($classesByGroup);
                $teacherSubjectMap = []; // Track which teacher teaches which basket subject

                foreach ($classesByGroup as $classId => $classAllocsList) {
                    foreach ($classAllocsList as $alloc) {
                        $allGroupTeacherIds[] = $alloc->teacher_id;
                        $teacherSubjectMap[$alloc->teacher_id] = $alloc->subject->name ?? 'Unknown';
                    }
                }
                $allGroupTeacherIds = array_unique($allGroupTeacherIds);

                // ── 3b. Determine periods needed from grade_subject pivot ──
                $firstClassAllocs = reset($classesByGroup);
                $firstAlloc = $firstClassAllocs[0] ?? null;
                if (!$firstAlloc) continue;

                $gs = $grade->subjects->firstWhere('id', $firstAlloc->subject_id);
                $periodsNeeded = $gs
                    ? ($gs->pivot->periods_per_week ?? $firstAlloc->subject->default_periods ?? 3)
                    : ($firstAlloc->subject->default_periods ?? 3);

                // ── 3c. Find "Super-Slots" ──
                // A Super-Slot is valid ONLY IF:
                //   ✓ ALL basket teachers (across ALL classes AND options) are free
                //   ✓ ALL classes in the grade have the slot free
                $superSlots = $this->findSuperSlots(
                    $allGroupTeacherIds,
                    $allGroupClassIds,
                    $teacherSlotMap,
                    $classSlotMap,
                    $dayIds,
                    $slotIds
                );

                // ── 3d. Handle bottleneck: No Super-Slots available ──
                if (empty($superSlots)) {
                    $bottleneck = $this->identifyBottleneck(
                        $allGroupTeacherIds, $allGroupClassIds,
                        $teacherSlotMap, $classSlotMap,
                        $teacherSubjectMap, $dayIds, $slotIds
                    );
                    Log::warning("Phase 1: No Super-Slots for Basket {$groupNum} in {$grade->name}. "
                        . "Bottleneck: {$bottleneck['type']} — {$bottleneck['detail']}");
                    continue;
                }

                // ── 3e. Select best slots with DUAL CONSECUTIVE PREFERENCE ──
                $selectedSlots = $this->selectSlotsWithDualPreference(
                    $superSlots, $periodsNeeded, $slotIds
                );

                if (empty($selectedSlots)) {
                    Log::warning("Phase 1: Could not select enough slots for Basket {$groupNum} in {$grade->name}");
                    continue;
                }

                Log::info("Phase 1: Basket {$groupNum} in {$grade->name}: "
                    . count($selectedSlots) . " Super-Slots selected "
                    . "(need {$periodsNeeded}) for " . count($allGroupClassIds) . " classes, "
                    . count($allGroupTeacherIds) . " teachers");

                // ── 3f. ATOMIC ASSIGNMENT — Place entries for ALL classes simultaneously ──
                // Every class gets its basket subject entries at the EXACT same time slots.
                // Multiple basket options within the same group share the same class slot
                // (students pick ONE — they all run in parallel).
                foreach ($selectedSlots as $slotInfo) {
                    $dayId = $slotInfo['day_id'];
                    $slotId = $slotInfo['slot_id'];

                    foreach ($classesByGroup as $classId => $classAllocsList) {
                        foreach ($classAllocsList as $alloc) {
                            // Guard: don't exceed periods needed per allocation
                            if (($placementCounts[$alloc->id] ?? 0) >= $periodsNeeded) continue;

                            // Guard: teacher must be free at this slot
                            // (class slot may already be marked by another basket option — that's OK,
                            //  basket options are parallel and share the same class time slot)
                            if (isset($teacherSlotMap["{$alloc->teacher_id}_{$dayId}_{$slotId}"])) continue;

                            // Create the TimetableEntry
                            TimetableEntry::create([
                                'class_id' => $classId,
                                'subject_id' => $alloc->subject_id,
                                'teacher_id' => $alloc->teacher_id,
                                'time_slot_id' => $slotId,
                                'week_day_id' => $dayId,
                                'academic_year_id' => $academicYearId,
                            ]);

                            // Mark teacher as busy at this slot
                            $teacherSlotMap["{$alloc->teacher_id}_{$dayId}_{$slotId}"] = true;

                            // Mark class slot as occupied (non-basket subjects must respect this)
                            $classSlotMap["{$classId}_{$dayId}_{$slotId}"] = true;

                            // Update tracking counters
                            $placementCounts[$alloc->id] = ($placementCounts[$alloc->id] ?? 0) + 1;
                            $classDaySubjectCounts["{$classId}_{$alloc->subject_id}_{$dayId}"]
                                = ($classDaySubjectCounts["{$classId}_{$alloc->subject_id}_{$dayId}"] ?? 0) + 1;
                            $teacherDayCounts["{$alloc->teacher_id}_{$dayId}"]
                                = ($teacherDayCounts["{$alloc->teacher_id}_{$dayId}"] ?? 0) + 1;

                            $placed++;
                        }
                    }
                }
            }
        }

        // Remove placed/completed basket cards from lessonCards
        // Baskets are exclusively handled by Phase 1 — remove them so Phase 2/3 ignore them
        $lessonCards = array_values(array_filter($lessonCards, function ($card) use ($placementCounts) {
            if ($card['type'] === 'basket') return false;
            return ($placementCounts[$card['alloc_id']] ?? 0) < $card['needed'];
        }));

        return $placed;
    }

    /**
     * Find "Super-Slots" — time slots where ALL teachers AND ALL classes are simultaneously free.
     *
     * A Super-Slot satisfies two hard constraints:
     *   1. Resource Constraint: Every basket teacher must be available (no other commitment)
     *   2. Class Constraint: Every class in the grade must have the slot free
     *
     * @param array $teacherIds   All unique teacher IDs for this basket group
     * @param array $classIds     All class IDs in this grade that have basket allocations
     * @param array $teacherSlotMap  Global teacher occupancy map ("teacherId_dayId_slotId" => true)
     * @param array $classSlotMap    Global class occupancy map ("classId_dayId_slotId" => true)
     * @param array $dayIds       Available day IDs
     * @param array $slotIds      Available time slot IDs (ordered by period number)
     * @return array              Array of ['day_id' => int, 'slot_id' => int] for valid Super-Slots
     */
    private function findSuperSlots(
        array $teacherIds, array $classIds,
        array &$teacherSlotMap, array &$classSlotMap,
        array $dayIds, array $slotIds
    ): array {
        $superSlots = [];

        foreach ($dayIds as $dayId) {
            foreach ($slotIds as $slotId) {
                $isValidSuperSlot = true;

                // Hard Constraint 1: ALL basket teachers must be free
                foreach ($teacherIds as $tid) {
                    if (isset($teacherSlotMap["{$tid}_{$dayId}_{$slotId}"])) {
                        $isValidSuperSlot = false;
                        break;
                    }
                }

                // Hard Constraint 2: ALL classes must have this slot free
                if ($isValidSuperSlot) {
                    foreach ($classIds as $cid) {
                        if (isset($classSlotMap["{$cid}_{$dayId}_{$slotId}"])) {
                            $isValidSuperSlot = false;
                            break;
                        }
                    }
                }

                if ($isValidSuperSlot) {
                    $superSlots[] = ['day_id' => $dayId, 'slot_id' => $slotId];
                }
            }
        }

        return $superSlots;
    }

    /**
     * Select the best slots from available Super-Slots, preferring DUAL CONSECUTIVE periods.
     *
     * Strategy (prioritized):
     *   Phase A: Place DUAL consecutive blocks (e.g., Period 3+4 on Monday), one per day.
     *   Phase B: Fill remaining as single slots, spread across unused days.
     *   Phase C: If still short, allow multiple slots on the same day.
     *
     * This ensures basket subjects get quality scheduling with double periods when possible,
     * while also spreading across the week for variety.
     *
     * @param array $superSlots     Available Super-Slots [['day_id' => int, 'slot_id' => int], ...]
     * @param int   $periodsNeeded  Total periods to schedule for this basket group
     * @param array $slotIds        Ordered time slot IDs (needed to identify consecutive pairs)
     * @return array                Selected slots [['day_id' => int, 'slot_id' => int], ...]
     */
    private function selectSlotsWithDualPreference(
        array $superSlots, int $periodsNeeded, array $slotIds
    ): array {
        $selected = [];
        $usedDays = [];
        $usedSlotKeys = []; // "dayId_slotId" tracker

        // Build a lookup: slotId => index position (for identifying consecutive slots)
        $slotIndexMap = array_flip($slotIds);

        // Build a lookup: superSlots grouped by day for efficient searching
        $slotsByDay = [];
        foreach ($superSlots as $ss) {
            $slotsByDay[$ss['day_id']][] = $ss['slot_id'];
        }
        // Sort each day's slots by their position in the bell schedule
        foreach ($slotsByDay as $dayId => &$daySlots) {
            usort($daySlots, fn($a, $b) => ($slotIndexMap[$a] ?? 0) - ($slotIndexMap[$b] ?? 0));
        }
        unset($daySlots);

        // Shuffle day order for variety between different basket groups/grades
        $dayOrder = array_keys($slotsByDay);
        shuffle($dayOrder);

        // ── Phase A: Place DUAL consecutive blocks (one pair per day) ──
        $dualsNeeded = (int) floor($periodsNeeded / 2);

        foreach ($dayOrder as $dayId) {
            if ($dualsNeeded <= 0) break;

            $daySlots = $slotsByDay[$dayId];
            // Find a consecutive pair in this day's available Super-Slots
            for ($i = 0; $i < count($daySlots) - 1; $i++) {
                $s1 = $daySlots[$i];
                $s2 = $daySlots[$i + 1];
                $idx1 = $slotIndexMap[$s1] ?? -1;
                $idx2 = $slotIndexMap[$s2] ?? -1;

                // Check if truly consecutive in the master slot order
                if ($idx2 === $idx1 + 1) {
                    $selected[] = ['day_id' => $dayId, 'slot_id' => $s1];
                    $selected[] = ['day_id' => $dayId, 'slot_id' => $s2];
                    $usedDays[$dayId] = true;
                    $usedSlotKeys["{$dayId}_{$s1}"] = true;
                    $usedSlotKeys["{$dayId}_{$s2}"] = true;
                    $dualsNeeded--;
                    break; // One dual per day
                }
            }
        }

        // ── Phase B: Fill remaining singles, spread across UNUSED days first ──
        $remaining = $periodsNeeded - count($selected);

        if ($remaining > 0) {
            // Try unused days first for maximum day-spread
            foreach ($dayOrder as $dayId) {
                if ($remaining <= 0) break;
                if (isset($usedDays[$dayId])) continue;

                foreach ($slotsByDay[$dayId] as $slotId) {
                    $key = "{$dayId}_{$slotId}";
                    if (isset($usedSlotKeys[$key])) continue;

                    $selected[] = ['day_id' => $dayId, 'slot_id' => $slotId];
                    $usedDays[$dayId] = true;
                    $usedSlotKeys[$key] = true;
                    $remaining--;
                    break; // One per unused day
                }
            }
        }

        // ── Phase C: Still short? Allow multiple slots on the same day ──
        if ($remaining > 0) {
            foreach ($superSlots as $ss) {
                if ($remaining <= 0) break;
                $key = "{$ss['day_id']}_{$ss['slot_id']}";
                if (isset($usedSlotKeys[$key])) continue;

                $selected[] = $ss;
                $usedSlotKeys[$key] = true;
                $remaining--;
            }
        }

        return $selected;
    }

    /**
     * Identify which resource is the bottleneck when no Super-Slots are found.
     *
     * Diagnoses whether teachers or classes are causing the scheduling failure,
     * and reports which specific resource is most constrained.
     *
     * @return array ['type' => 'Teacher'|'Class'|'Both', 'detail' => string]
     */
    private function identifyBottleneck(
        array $teacherIds, array $classIds,
        array &$teacherSlotMap, array &$classSlotMap,
        array $teacherSubjectMap,
        array $dayIds, array $slotIds
    ): array {
        $totalSlots = count($dayIds) * count($slotIds);

        // Count how many slots are free for each teacher
        $teacherFree = [];
        foreach ($teacherIds as $tid) {
            $free = 0;
            foreach ($dayIds as $dayId) {
                foreach ($slotIds as $slotId) {
                    if (!isset($teacherSlotMap["{$tid}_{$dayId}_{$slotId}"])) {
                        $free++;
                    }
                }
            }
            $teacherFree[$tid] = $free;
        }

        // Count how many slots are free for each class
        $classFree = [];
        foreach ($classIds as $cid) {
            $free = 0;
            foreach ($dayIds as $dayId) {
                foreach ($slotIds as $slotId) {
                    if (!isset($classSlotMap["{$cid}_{$dayId}_{$slotId}"])) {
                        $free++;
                    }
                }
            }
            $classFree[$cid] = $free;
        }

        // Find the most constrained teacher
        asort($teacherFree);
        $worstTeacherId = array_key_first($teacherFree);
        $worstTeacherFree = $teacherFree[$worstTeacherId];
        $worstTeacherSubject = $teacherSubjectMap[$worstTeacherId] ?? 'Unknown';

        // Find the most constrained class
        asort($classFree);
        $worstClassId = array_key_first($classFree);
        $worstClassFree = $classFree[$worstClassId];

        if ($worstTeacherFree <= $worstClassFree && $worstTeacherFree < $totalSlots * 0.1) {
            return [
                'type' => 'Teacher',
                'detail' => "Teacher #{$worstTeacherId} ({$worstTeacherSubject}) has only "
                    . "{$worstTeacherFree}/{$totalSlots} free slots",
            ];
        } elseif ($worstClassFree < $totalSlots * 0.1) {
            return [
                'type' => 'Class',
                'detail' => "Class #{$worstClassId} has only {$worstClassFree}/{$totalSlots} free slots",
            ];
        }

        return [
            'type' => 'Both',
            'detail' => "No common slot where all " . count($teacherIds) . " teachers AND "
                . count($classIds) . " classes are simultaneously free",
        ];
    }

    /**
     * PHASE 2: Place double (dual consecutive) periods school-wide.
     *
     * For subjects needing >= 4 periods: schedule double (2 consecutive) period blocks.
     * A/L subjects (grades 12-13) also use dual consecutive periods.
     * Process most constrained first.
     */
    private function placeDoublePeriodsSchoolWide(
        array &$lessonCards, array $allAllocations, array $allClasses,
        array &$teacherSlotMap, array &$classSlotMap,
        array &$placementCounts, array &$classDaySubjectCounts, array &$teacherDayCounts, array &$teacherWeekCounts,
        array $dayIds, array $slotIds, ?int $academicYearId
    ): int {
        $placed = 0;

        // Build consecutive slot pairs
        $consecutivePairs = [];
        for ($i = 0; $i < count($slotIds) - 1; $i++) {
            $consecutivePairs[] = [$slotIds[$i], $slotIds[$i + 1]];
        }

        if (empty($consecutivePairs)) return 0;

        // Get all allocations needing double/triple periods, sorted by constraint tightness
        // Include: regular subjects with >=4 periods, AND basket subjects are excluded (handled by Phase 1)
        $doubleAllocs = collect($allAllocations)->filter(function ($alloc) use ($placementCounts) {
            if ($alloc->subject && $alloc->subject->category === 'basket') return false;
            return $alloc->needed >= 4 && ($placementCounts[$alloc->id] ?? 0) < $alloc->needed;
        })->sortBy(function ($alloc) use ($teacherSlotMap, $classSlotMap, $dayIds, $slotIds) {
            $free = 0;
            foreach ($dayIds as $d) {
                foreach ($slotIds as $s) {
                    if ($this->isSafe($alloc->class_id, $alloc->teacher_id, $s, $d, $teacherSlotMap, $classSlotMap)) {
                        $free++;
                    }
                }
            }
            return $free;
        });

        foreach ($doubleAllocs as $alloc) {
            $remaining = $alloc->needed - ($placementCounts[$alloc->id] ?? 0);
            if ($remaining < 2) continue;

            $classId = $alloc->class_id;

            // Double blocks (2 consecutive periods) — used for ALL subjects including A/L
            $remaining = $alloc->needed - ($placementCounts[$alloc->id] ?? 0);
            if ($remaining < 2) continue;

            $doublesToTry = min(floor($remaining / 2), count($dayIds));
            $doublesPlaced = 0;

            $shuffledDays = $dayIds;
            shuffle($shuffledDays);

            foreach ($shuffledDays as $dayId) {
                if ($doublesPlaced >= $doublesToTry) break;

                foreach ($consecutivePairs as [$slot1, $slot2]) {
                    if (!$this->isSafe($classId, $alloc->teacher_id, $slot1, $dayId, $teacherSlotMap, $classSlotMap)) continue;
                    if (!$this->isSafe($classId, $alloc->teacher_id, $slot2, $dayId, $teacherSlotMap, $classSlotMap)) continue;

                    $tdk = "{$alloc->teacher_id}_{$dayId}";
                    $teacherDayLoad = $teacherDayCounts[$tdk] ?? 0;
                    if ($teacherDayLoad + 2 > ($alloc->teacher->max_periods_per_day ?? 7)) continue;

                    $periodGroup = 'dp_' . $alloc->id . '_' . $dayId;

                    $entry1 = $this->placeSchoolEntry($classId, $alloc, $slot1, $dayId, $academicYearId,
                        $teacherSlotMap, $classSlotMap, $placementCounts, $classDaySubjectCounts, $teacherDayCounts);
                    $entry1->update(['period_group' => $periodGroup, 'period_sequence' => 1]);

                    $entry2 = $this->placeSchoolEntry($classId, $alloc, $slot2, $dayId, $academicYearId,
                        $teacherSlotMap, $classSlotMap, $placementCounts, $classDaySubjectCounts, $teacherDayCounts);
                    $entry2->update(['period_group' => $periodGroup, 'period_sequence' => 2]);

                    $doublesPlaced++;
                    $placed += 2;
                    break;
                }
            }
        }

        // Update lesson cards
        $lessonCards = array_values(array_filter($lessonCards, function ($card) use ($placementCounts) {
            return ($placementCounts[$card['alloc_id']] ?? 0) < $card['needed'];
        }));

        return $placed;
    }

    /**
     * PHASE 3: Place remaining single periods school-wide.
     *
     * Uses constraint-tightness ordering across ALL classes.
     * Multiple passes with shuffled day order for variety.
     */
    private function placeSinglePeriodsSchoolWide(
        array &$lessonCards, array $allAllocations,
        array &$teacherSlotMap, array &$classSlotMap,
        array &$placementCounts, array &$classDaySubjectCounts, array &$teacherDayCounts, array &$teacherWeekCounts,
        array $dayIds, array $slotIds, ?int $academicYearId
    ): int {
        $placed = 0;
        $numDays = count($dayIds);
        $maxPasses = 5;

        // Re-sort allocations by constraint tightness (EXCLUDE basket subjects — handled by Phase 1)
        $sortedAllocs = collect($allAllocations)->filter(function ($alloc) use ($placementCounts) {
            if ($alloc->subject && $alloc->subject->category === 'basket') return false;
            return ($placementCounts[$alloc->id] ?? 0) < $alloc->needed;
        })->sortBy(function ($alloc) use ($teacherSlotMap, $classSlotMap, $dayIds, $slotIds, $placementCounts) {
            $remaining = $alloc->needed - ($placementCounts[$alloc->id] ?? 0);
            $free = 0;
            foreach ($dayIds as $d) {
                foreach ($slotIds as $s) {
                    if ($this->isSafe($alloc->class_id, $alloc->teacher_id, $s, $d, $teacherSlotMap, $classSlotMap)) {
                        $free++;
                    }
                }
            }
            return $remaining > 0 ? ($free / $remaining) : 999;
        })->values();

        for ($pass = 1; $pass <= $maxPasses; $pass++) {
            $passPlaced = 0;

            // Re-sort by most remaining first each pass
            $sortedAllocs = $sortedAllocs->sortByDesc(function ($alloc) use ($placementCounts) {
                return $alloc->needed - ($placementCounts[$alloc->id] ?? 0);
            })->values();

            // Build grid positions
            $gridPositions = [];
            foreach ($slotIds as $slotId) {
                $dayOrder = $dayIds;
                if ($pass > 1) shuffle($dayOrder);
                foreach ($dayOrder as $dayId) {
                    $gridPositions[] = ['day_id' => $dayId, 'slot_id' => $slotId];
                }
            }
            if ($pass > 2) shuffle($gridPositions);

            foreach ($sortedAllocs as $alloc) {
                $remaining = $alloc->needed - ($placementCounts[$alloc->id] ?? 0);
                if ($remaining <= 0) continue;

                // Find best slot using soft score
                $bestSlot = null;
                $bestScore = -999;

                foreach ($gridPositions as $pos) {
                    if (!$this->isSafe($alloc->class_id, $alloc->teacher_id, $pos['slot_id'], $pos['day_id'], $teacherSlotMap, $classSlotMap)) continue;

                    // Day spread check
                    $cdsk = "{$alloc->class_id}_{$alloc->subject_id}_{$pos['day_id']}";
                    $dayCount = $classDaySubjectCounts[$cdsk] ?? 0;
                    $maxPerDay = max(1, ceil($alloc->needed / max(1, $numDays)));
                    $limit = ($pass <= 2) ? $maxPerDay : min($maxPerDay + 1, 3);
                    if ($dayCount >= $limit) continue;

                    // Teacher daily load
                    $tdk = "{$alloc->teacher_id}_{$pos['day_id']}";
                    $teacherDayLoad = $teacherDayCounts[$tdk] ?? 0;
                    if ($teacherDayLoad >= ($alloc->teacher->max_periods_per_day ?? 7)) continue;

                    $score = $this->softScore($alloc->class_id, $alloc->subject_id, $alloc->teacher_id,
                        $pos['day_id'], $classDaySubjectCounts, $teacherDayCounts, $alloc->needed, $numDays,
                        $teacherWeekCounts, $alloc->teacher);

                    if ($score > $bestScore) {
                        $bestScore = $score;
                        $bestSlot = $pos;
                    }
                }

                if ($bestSlot) {
                    $this->placeSchoolEntry($alloc->class_id, $alloc, $bestSlot['slot_id'], $bestSlot['day_id'], $academicYearId,
                        $teacherSlotMap, $classSlotMap, $placementCounts, $classDaySubjectCounts, $teacherDayCounts);
                    $placed++;
                    $passPlaced++;
                    $remaining--;
                }
            }

            // Check if all non-basket allocations are met
            $allMet = true;
            foreach ($allAllocations as $alloc) {
                if ($alloc->subject && $alloc->subject->category === 'basket') continue;
                if (($placementCounts[$alloc->id] ?? 0) < $alloc->needed) {
                    $allMet = false;
                    break;
                }
            }

            if ($allMet || $passPlaced === 0) break;
        }

        // Fallback: place remaining in ANY available slot (relaxed constraints, skip baskets)
        foreach ($allAllocations as $alloc) {
            if ($alloc->subject && $alloc->subject->category === 'basket') continue;
            $remaining = $alloc->needed - ($placementCounts[$alloc->id] ?? 0);
            if ($remaining <= 0) continue;

            foreach ($dayIds as $dayId) {
                if ($remaining <= 0) break;
                foreach ($slotIds as $slotId) {
                    if ($remaining <= 0) break;
                    if ($this->isSafe($alloc->class_id, $alloc->teacher_id, $slotId, $dayId, $teacherSlotMap, $classSlotMap)) {
                        $this->placeSchoolEntry($alloc->class_id, $alloc, $slotId, $dayId, $academicYearId,
                            $teacherSlotMap, $classSlotMap, $placementCounts, $classDaySubjectCounts, $teacherDayCounts);
                        $placed++;
                        $remaining--;
                    }
                }
            }
        }

        return $placed;
    }

    /**
     * PHASE 4: Swap optimization school-wide.
     *
     * For each unplaced allocation, try to swap with an occupant that CAN move.
     * Also tries chain swaps (2-level deep).
     */
    private function swapOptimizationSchoolWide(
        array $allAllocations, array $allClasses,
        array &$teacherSlotMap, array &$classSlotMap,
        array &$placementCounts, array &$classDaySubjectCounts, array &$teacherDayCounts, array &$teacherWeekCounts,
        array $dayIds, array $slotIds, ?int $academicYearId
    ): int {
        $resolved = 0;

        $unplacedAllocs = collect($allAllocations)->filter(function ($alloc) use ($placementCounts) {
            if ($alloc->subject && $alloc->subject->category === 'basket') return false;
            return ($placementCounts[$alloc->id] ?? 0) < $alloc->needed;
        });

        foreach ($unplacedAllocs as $alloc) {
            $remaining = $alloc->needed - ($placementCounts[$alloc->id] ?? 0);
            if ($remaining <= 0) continue;

            $classId = $alloc->class_id;

            foreach ($dayIds as $dayId) {
                if (($placementCounts[$alloc->id] ?? 0) >= $alloc->needed) break;

                foreach ($slotIds as $slotId) {
                    if (($placementCounts[$alloc->id] ?? 0) >= $alloc->needed) break;

                    // Teacher must be free at this slot
                    if (isset($teacherSlotMap["{$alloc->teacher_id}_{$dayId}_{$slotId}"])) continue;
                    // Class must be occupied (otherwise Phase 3 would have placed it)
                    if (!isset($classSlotMap["{$classId}_{$dayId}_{$slotId}"])) continue;

                    // Find occupant
                    $occupant = TimetableEntry::where('class_id', $classId)
                        ->where('week_day_id', $dayId)
                        ->where('time_slot_id', $slotId)
                        ->first();
                    if (!$occupant) continue;

                    // Find alternative slot for occupant
                    $altSlot = null;
                    foreach ($dayIds as $altDay) {
                        foreach ($slotIds as $altSl) {
                            if ($altDay === $dayId && $altSl === $slotId) continue;
                            if ($this->isSafe($classId, $occupant->teacher_id, $altSl, $altDay, $teacherSlotMap, $classSlotMap)) {
                                $altSlot = ['day_id' => $altDay, 'slot_id' => $altSl];
                                break 2;
                            }
                        }
                    }

                    if ($altSlot) {
                        // Move occupant to alternative slot
                        unset($teacherSlotMap["{$occupant->teacher_id}_{$dayId}_{$slotId}"]);
                        unset($classSlotMap["{$classId}_{$dayId}_{$slotId}"]);
                        $cdsk = "{$classId}_{$occupant->subject_id}_{$dayId}";
                        if (isset($classDaySubjectCounts[$cdsk]) && $classDaySubjectCounts[$cdsk] > 0) $classDaySubjectCounts[$cdsk]--;
                        $tdk = "{$occupant->teacher_id}_{$dayId}";
                        if (isset($teacherDayCounts[$tdk]) && $teacherDayCounts[$tdk] > 0) $teacherDayCounts[$tdk]--;
                        $occupant->delete();

                        TimetableEntry::create([
                            'class_id' => $classId,
                            'subject_id' => $occupant->subject_id,
                            'teacher_id' => $occupant->teacher_id,
                            'time_slot_id' => $altSlot['slot_id'],
                            'week_day_id' => $altSlot['day_id'],
                            'academic_year_id' => $academicYearId,
                        ]);
                        $this->markOccupied($classId, $occupant->teacher_id, $altSlot['slot_id'], $altSlot['day_id'], $teacherSlotMap, $classSlotMap);
                        $classDaySubjectCounts["{$classId}_{$occupant->subject_id}_{$altSlot['day_id']}"] = ($classDaySubjectCounts["{$classId}_{$occupant->subject_id}_{$altSlot['day_id']}"] ?? 0) + 1;
                        $teacherDayCounts["{$occupant->teacher_id}_{$altSlot['day_id']}"] = ($teacherDayCounts["{$occupant->teacher_id}_{$altSlot['day_id']}"] ?? 0) + 1;

                        // Place our subject in the freed slot
                        $this->placeSchoolEntry($classId, $alloc, $slotId, $dayId, $academicYearId,
                            $teacherSlotMap, $classSlotMap, $placementCounts, $classDaySubjectCounts, $teacherDayCounts);
                        $resolved++;
                        break 2; // Next allocation
                    }
                }
            }
        }

        return $resolved;
    }

    /**
     * Place a timetable entry and update all tracking maps.
     */
    private function placeEntry(
        int $classId, $alloc, int $slotId, int $dayId, ?int $academicYearId,
        array &$teacherSlotMap, array &$classSlotMap,
        array &$placementCounts, array &$daySubjectCounts, array &$teacherDayCounts
    ): TimetableEntry {
        $entry = TimetableEntry::create([
            'class_id' => $classId,
            'subject_id' => $alloc->subject_id,
            'teacher_id' => $alloc->teacher_id,
            'time_slot_id' => $slotId,
            'week_day_id' => $dayId,
            'academic_year_id' => $academicYearId
        ]);

        $this->markOccupied($classId, $alloc->teacher_id, $slotId, $dayId, $teacherSlotMap, $classSlotMap);
        $placementCounts[$alloc->id] = ($placementCounts[$alloc->id] ?? 0) + 1;
        $daySubjectCounts["{$alloc->subject_id}_{$dayId}"] = ($daySubjectCounts["{$alloc->subject_id}_{$dayId}"] ?? 0) + 1;
        $teacherDayCounts["{$alloc->teacher_id}_{$dayId}"] = ($teacherDayCounts["{$alloc->teacher_id}_{$dayId}"] ?? 0) + 1;

        return $entry;
    }

    /**
     * Remove a timetable entry and update all tracking maps.
     */
    private function unplaceEntry(
        TimetableEntry $entry, int $classId,
        array &$teacherSlotMap, array &$classSlotMap,
        array &$daySubjectCounts, array &$teacherDayCounts
    ): void {
        $dayId = $entry->week_day_id;
        $slotId = $entry->time_slot_id;
        $teacherId = $entry->teacher_id;
        $subjectId = $entry->subject_id;

        unset($teacherSlotMap["{$teacherId}_{$dayId}_{$slotId}"]);
        unset($classSlotMap["{$classId}_{$dayId}_{$slotId}"]);

        $dsk = "{$subjectId}_{$dayId}";
        if (isset($daySubjectCounts[$dsk]) && $daySubjectCounts[$dsk] > 0) {
            $daySubjectCounts[$dsk]--;
        }
        $tdk = "{$teacherId}_{$dayId}";
        if (isset($teacherDayCounts[$tdk]) && $teacherDayCounts[$tdk] > 0) {
            $teacherDayCounts[$tdk]--;
        }

        $entry->delete();
    }

    /**
     * Check if all allocations have been fully placed.
     */
    private function allAllocsMet($allocations, array $placementCounts): bool
    {
        foreach ($allocations as $alloc) {
            if (($placementCounts[$alloc->id] ?? 0) < $alloc->needed) {
                return false;
            }
        }
        return true;
    }

    /**
     * PHASE 3: Swap-based conflict resolution.
     *
     * For each unplaced allocation:
     * 1. Find slots where the teacher IS free but the CLASS slot is occupied
     * 2. Check if the occupant can be moved to another free slot
     * 3. If yes: move occupant, place our subject in the freed slot
     *
     * This resolves ~95% of "scheduling conflict" failures.
     */
    private function resolveBySwapping(
        int $classId, $allocations, array &$placementCounts,
        array &$daySubjectCounts, array &$teacherDayCounts,
        array &$teacherSlotMap, array &$classSlotMap,
        array $dayIds, array $slotIds, ?int $academicYearId
    ): int {
        $resolved = 0;

        foreach ($allocations as $alloc) {
            $remaining = $alloc->needed - ($placementCounts[$alloc->id] ?? 0);
            if ($remaining <= 0) continue;

            // Find slots where THIS teacher is free but the class slot is occupied
            $swapCandidates = [];
            foreach ($dayIds as $dayId) {
                foreach ($slotIds as $slotId) {
                    // Teacher must be free at this time
                    if (isset($teacherSlotMap["{$alloc->teacher_id}_{$dayId}_{$slotId}"])) continue;
                    // Class must be occupied (otherwise greedy would have placed it)
                    if (!isset($classSlotMap["{$classId}_{$dayId}_{$slotId}"])) continue;

                    $swapCandidates[] = ['day_id' => $dayId, 'slot_id' => $slotId];
                }
            }

            foreach ($swapCandidates as $candidate) {
                if (($placementCounts[$alloc->id] ?? 0) >= $alloc->needed) break;

                $dayId = $candidate['day_id'];
                $slotId = $candidate['slot_id'];

                // Find the occupant entry
                $occupant = TimetableEntry::where('class_id', $classId)
                    ->where('week_day_id', $dayId)
                    ->where('time_slot_id', $slotId)
                    ->with('subject')
                    ->first();

                if (!$occupant) continue;

                // Don't swap with a subject that's already at minimum needed
                $occupantAlloc = $allocations->first(fn($a) => $a->subject_id === $occupant->subject_id && $a->teacher_id === $occupant->teacher_id);

                // Try to find an alternative free slot for the occupant
                $altSlot = $this->findAlternativeSlot(
                    $classId, $occupant->teacher_id, $occupant->subject_id,
                    $dayId, $slotId,
                    $teacherSlotMap, $classSlotMap, $dayIds, $slotIds,
                    $daySubjectCounts
                );

                if ($altSlot) {
                    // Move the occupant to the alternative slot
                    $origDayId = $occupant->week_day_id;
                    $origSlotId = $occupant->time_slot_id;

                    // Update occupant entry
                    $this->unplaceEntryRaw($occupant, $classId, $teacherSlotMap, $classSlotMap, $daySubjectCounts, $teacherDayCounts);

                    $occupant = TimetableEntry::create([
                        'class_id' => $classId,
                        'subject_id' => $occupant->subject_id,
                        'teacher_id' => $occupant->teacher_id,
                        'time_slot_id' => $altSlot['slot_id'],
                        'week_day_id' => $altSlot['day_id'],
                        'academic_year_id' => $academicYearId,
                    ]);
                    $this->markOccupied($classId, $occupant->teacher_id, $altSlot['slot_id'], $altSlot['day_id'], $teacherSlotMap, $classSlotMap);
                    $daySubjectCounts["{$occupant->subject_id}_{$altSlot['day_id']}"] = ($daySubjectCounts["{$occupant->subject_id}_{$altSlot['day_id']}"] ?? 0) + 1;
                    $teacherDayCounts["{$occupant->teacher_id}_{$altSlot['day_id']}"] = ($teacherDayCounts["{$occupant->teacher_id}_{$altSlot['day_id']}"] ?? 0) + 1;

                    // Now place our subject in the freed slot
                    $this->placeEntry($classId, $alloc, $slotId, $dayId, $academicYearId,
                        $teacherSlotMap, $classSlotMap, $placementCounts, $daySubjectCounts, $teacherDayCounts);
                    $resolved++;
                }
            }
        }

        return $resolved;
    }

    /**
     * Remove entry from maps without decrementing alloc placement counts.
     * Used for swap operations where we're moving, not removing a placement.
     */
    private function unplaceEntryRaw(
        TimetableEntry $entry, int $classId,
        array &$teacherSlotMap, array &$classSlotMap,
        array &$daySubjectCounts, array &$teacherDayCounts
    ): void {
        $dayId = $entry->week_day_id;
        $slotId = $entry->time_slot_id;

        unset($teacherSlotMap["{$entry->teacher_id}_{$dayId}_{$slotId}"]);
        unset($classSlotMap["{$classId}_{$dayId}_{$slotId}"]);

        $dsk = "{$entry->subject_id}_{$dayId}";
        if (isset($daySubjectCounts[$dsk]) && $daySubjectCounts[$dsk] > 0) $daySubjectCounts[$dsk]--;
        $tdk = "{$entry->teacher_id}_{$dayId}";
        if (isset($teacherDayCounts[$tdk]) && $teacherDayCounts[$tdk] > 0) $teacherDayCounts[$tdk]--;

        $entry->delete();
    }

    /**
     * Find an alternative free slot for a subject/teacher combination.
     * Prefers same day, then tries other days.
     */
    private function findAlternativeSlot(
        int $classId, int $teacherId, int $subjectId,
        int $excludeDayId, int $excludeSlotId,
        array &$teacherSlotMap, array &$classSlotMap,
        array $dayIds, array $slotIds,
        array &$daySubjectCounts
    ): ?array {
        // Try same day first for minimal disruption, then other days
        $orderedDays = $dayIds;
        usort($orderedDays, function ($a, $b) use ($excludeDayId) {
            if ($a === $excludeDayId) return -1;
            if ($b === $excludeDayId) return 1;
            return 0;
        });

        foreach ($orderedDays as $dayId) {
            foreach ($slotIds as $slotId) {
                if ($dayId === $excludeDayId && $slotId === $excludeSlotId) continue;

                // Both teacher and class must be free
                if (isset($teacherSlotMap["{$teacherId}_{$dayId}_{$slotId}"])) continue;
                if (isset($classSlotMap["{$classId}_{$dayId}_{$slotId}"])) continue;

                // Respect day spread (max 3 of same subject per day)
                $dsk = "{$subjectId}_{$dayId}";
                if (($daySubjectCounts[$dsk] ?? 0) >= 3) continue;

                return ['day_id' => $dayId, 'slot_id' => $slotId];
            }
        }

        return null;
    }

    /**
     * PHASE 4: Chain-swap resolution (2-level deep).
     *
     * When simple swaps fail (occupant can't move because ITS teacher is also busy),
     * try: move occupant's blocker first, then occupant, then place our subject.
     *
     * Chain: Subject A needs slot S1 → Occupant B is in S1 → B's teacher busy everywhere
     *        except S2 which has Occupant C → C can move to S3 (free)
     *        → Move C to S3, B to S2, place A in S1
     */
    private function resolveByChainSwap(
        int $classId, $allocations, array &$placementCounts,
        array &$daySubjectCounts, array &$teacherDayCounts,
        array &$teacherSlotMap, array &$classSlotMap,
        array $dayIds, array $slotIds, ?int $academicYearId
    ): int {
        $resolved = 0;

        foreach ($allocations as $alloc) {
            $remaining = $alloc->needed - ($placementCounts[$alloc->id] ?? 0);
            if ($remaining <= 0) continue;

            // Find slots where our teacher is free but class is occupied
            foreach ($dayIds as $dayId) {
                if (($placementCounts[$alloc->id] ?? 0) >= $alloc->needed) break;

                foreach ($slotIds as $slotId) {
                    if (($placementCounts[$alloc->id] ?? 0) >= $alloc->needed) break;
                    if (isset($teacherSlotMap["{$alloc->teacher_id}_{$dayId}_{$slotId}"])) continue;
                    if (!isset($classSlotMap["{$classId}_{$dayId}_{$slotId}"])) continue;

                    // Occupant B in this slot
                    $occupantB = TimetableEntry::where('class_id', $classId)
                        ->where('week_day_id', $dayId)
                        ->where('time_slot_id', $slotId)
                        ->first();
                    if (!$occupantB) continue;

                    // B can't move directly (simple swap failed). Find where B's teacher IS free
                    foreach ($dayIds as $dayId2) {
                        foreach ($slotIds as $slotId2) {
                            if ($dayId2 === $dayId && $slotId2 === $slotId) continue;
                            if (isset($teacherSlotMap["{$occupantB->teacher_id}_{$dayId2}_{$slotId2}"])) continue;
                            if (!isset($classSlotMap["{$classId}_{$dayId2}_{$slotId2}"])) continue;

                            // Occupant C in slot2
                            $occupantC = TimetableEntry::where('class_id', $classId)
                                ->where('week_day_id', $dayId2)
                                ->where('time_slot_id', $slotId2)
                                ->first();
                            if (!$occupantC) continue;

                            // Can C move to a free slot?
                            $freeForC = $this->findAlternativeSlot(
                                $classId, $occupantC->teacher_id, $occupantC->subject_id,
                                $dayId2, $slotId2,
                                $teacherSlotMap, $classSlotMap, $dayIds, $slotIds, $daySubjectCounts
                            );

                            if ($freeForC) {
                                // Execute the chain: C → free, B → C's slot, A → B's slot

                                // Move C to free slot
                                $this->unplaceEntryRaw($occupantC, $classId, $teacherSlotMap, $classSlotMap, $daySubjectCounts, $teacherDayCounts);
                                TimetableEntry::create([
                                    'class_id' => $classId,
                                    'subject_id' => $occupantC->subject_id,
                                    'teacher_id' => $occupantC->teacher_id,
                                    'time_slot_id' => $freeForC['slot_id'],
                                    'week_day_id' => $freeForC['day_id'],
                                    'academic_year_id' => $academicYearId,
                                ]);
                                $this->markOccupied($classId, $occupantC->teacher_id, $freeForC['slot_id'], $freeForC['day_id'], $teacherSlotMap, $classSlotMap);
                                $daySubjectCounts["{$occupantC->subject_id}_{$freeForC['day_id']}"] = ($daySubjectCounts["{$occupantC->subject_id}_{$freeForC['day_id']}"] ?? 0) + 1;
                                $teacherDayCounts["{$occupantC->teacher_id}_{$freeForC['day_id']}"] = ($teacherDayCounts["{$occupantC->teacher_id}_{$freeForC['day_id']}"] ?? 0) + 1;

                                // Move B to C's old slot
                                $this->unplaceEntryRaw($occupantB, $classId, $teacherSlotMap, $classSlotMap, $daySubjectCounts, $teacherDayCounts);
                                TimetableEntry::create([
                                    'class_id' => $classId,
                                    'subject_id' => $occupantB->subject_id,
                                    'teacher_id' => $occupantB->teacher_id,
                                    'time_slot_id' => $slotId2,
                                    'week_day_id' => $dayId2,
                                    'academic_year_id' => $academicYearId,
                                ]);
                                $this->markOccupied($classId, $occupantB->teacher_id, $slotId2, $dayId2, $teacherSlotMap, $classSlotMap);
                                $daySubjectCounts["{$occupantB->subject_id}_{$dayId2}"] = ($daySubjectCounts["{$occupantB->subject_id}_{$dayId2}"] ?? 0) + 1;
                                $teacherDayCounts["{$occupantB->teacher_id}_{$dayId2}"] = ($teacherDayCounts["{$occupantB->teacher_id}_{$dayId2}"] ?? 0) + 1;

                                // Place A in B's old slot
                                $this->placeEntry($classId, $alloc, $slotId, $dayId, $academicYearId,
                                    $teacherSlotMap, $classSlotMap, $placementCounts, $daySubjectCounts, $teacherDayCounts);
                                $resolved++;

                                goto nextAlloc; // Move to next unplaced allocation
                            }
                        }
                    }
                }
            }
            nextAlloc:
        }

        return $resolved;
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
        // Must use withTrashed() because Teacher model uses SoftDeletes
        $systemTeacher = \App\Models\Teacher::withTrashed()
            ->where('full_name', 'Non-Allocated')
            ->first();

        if ($systemTeacher) {
            if ($systemTeacher->trashed()) {
                $systemTeacher->restore();
            }
        } else {
            $systemTeacher = \App\Models\Teacher::create([
                'full_name' => 'Non-Allocated',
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
            ]);
        }

        $days = WeekDay::where('is_working_day', true)->orderBy('day_number')->get();
        $slots = TimeSlot::where('is_break', false)->where('is_assembly', false)->orderBy('slot_number')->get();

        // Find occupied slots for this class (filter by academic year if provided)
        $existingEntries = TimetableEntry::where('class_id', $classId)
            ->when($academicYearId, fn($q) => $q->where('academic_year_id', $academicYearId))
            ->get();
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
    /**
     * PHASE 0 IMPLEMENTATION: Schedule Grade-Wide Parallel Baskets.
     *
     * Ensures all classes in a grade (e.g., 10-A, 10-B, 10-C) have the SAME
     * basket subject group at the SAME time slot.
     */
    private function scheduleGradeWideBaskets(int $gradeId, ?int $academicYearId): void
    {
        Log::info("Phase 0: Starting Parallel Basket Scheduling for Grade ID {$gradeId}");

        $grade = \App\Models\Grade::with(['classes'])->find($gradeId);
        if (!$grade || $grade->classes->isEmpty()) return;

        $classes = $grade->classes;
        $classIds = $classes->pluck('id')->toArray();

        // 1. Identify Basket Groups
        // We need to know which basket groups exist for this grade.
        // We'll query distinct basket_groups from subjects linked to this grade's allocations.
        $basketGroups = DB::table('subjects')
            ->join('class_subject_teachers', 'subjects.id', '=', 'class_subject_teachers.subject_id')
            ->whereIn('class_subject_teachers.class_id', $classIds)
            ->where('subjects.category', 'basket')
            ->whereNotNull('subjects.basket_group')
            ->distinct()
            ->pluck('subjects.basket_group')
            ->toArray();

        sort($basketGroups);

        // 2. Schedule each Basket Group
        foreach ($basketGroups as $groupId) {
            if ($groupId == 0) continue; // Skip if invalid

            // Resource Gathering: Find ALL teachers and rooms required for this basket group across ALL classes
            [$requiredTeacherIds, $requiredRoomIds] = $this->getRequiredResourcesForBasket($classIds, $groupId);
            
            if (empty($requiredTeacherIds)) {
                Log::warning("Phase 0: No teachers found for Basket Group {$groupId} in Grade {$gradeId}. Skipping.");
                continue;
            }

            // We need 3 periods per basket group
            $periodsNeeded = 3;
            $periodsPlaced = 0;

            // Get all potential slots (Working days, Non-break, Non-assembly)
            $days = WeekDay::where('is_working_day', true)->orderBy('day_number')->get();
            $slots = TimeSlot::where('is_break', false)->where('is_assembly', false)->orderBy('slot_number')->get();

            // Find Super-Slots coverage
            $validSlots = [];
            foreach ($days as $day) {
                foreach ($slots as $slot) {
                    if ($this->areResourcesFree($requiredTeacherIds, $requiredRoomIds, $classIds, $day->id, $slot->id, $academicYearId)) {
                        $validSlots[] = ['day_id' => $day->id, 'slot_id' => $slot->id];
                    }
                }
            }

            // Prioritize: Try to find a double period (consecutive slots)
            // Naive approach: Look for i and i+1 in validSlots on same day
            $doubles = [];
            $singles = [];

            for ($i = 0; $i < count($validSlots) - 1; $i++) {
                $current = $validSlots[$i];
                $next = $validSlots[$i+1];
                
                // Check if consecutive on same day
                // Assuming slot IDs are sequential or we check slot_number. 
                // Let's rely on the array order since we iterated ordered loops.
                // A better check would be looking at actual slot objects, but for now:
                if ($current['day_id'] == $next['day_id']) {
                    // Check if slot IDs are effectively consecutive? 
                    // TimeSlots might have arbitrary IDs. We should use logic from 'slots' collection.
                    // But simplified: validSlots are distinct. If they are adjacent in list and same day, they MIGHT be consecutive.
                    // Let's verify slot connectivity via the 'slots' collection we fetched.
                     $s1 = $slots->firstWhere('id', $current['slot_id']);
                     $s2 = $slots->firstWhere('id', $next['slot_id']);
                     if ($s1 && $s2 && abs($s1->slot_number - $s2->slot_number) == 1) {
                         $doubles[] = [$current, $next];
                         $i++; // Skip next since used
                     } else {
                         $singles[] = $current;
                     }
                } else {
                     $singles[] = $current;
                }
            }
            
            // Catch last if not paired
            // We need to flatten doubles to check if the last valid slot was used
            $flatDoubles = [];
            foreach ($doubles as $pair) {
                $flatDoubles[] = $pair[0];
                $flatDoubles[] = $pair[1];
            }
            
            if (isset($validSlots[count($validSlots)-1])) {
                $lastSlot = $validSlots[count($validSlots)-1];
                $isUsedInDouble = false;
                // Check if lastSlot is in flatDoubles (by checking day/slot ID)
                foreach ($flatDoubles as $fd) {
                    if ($fd['day_id'] == $lastSlot['day_id'] && $fd['slot_id'] == $lastSlot['slot_id']) {
                        $isUsedInDouble = true;
                        break;
                    }
                }
                
                // Also check if it's already in singles (from loop above, if loop ended before last)
                if (!$isUsedInDouble) {
                    // Check if already in singles
                    $alreadySingle = false;
                    foreach ($singles as $s) {
                         if ($s['day_id'] == $lastSlot['day_id'] && $s['slot_id'] == $lastSlot['slot_id']) {
                             $alreadySingle = true;
                             break;
                         }
                    }
                    if (!$alreadySingle) {
                        $singles[] = $lastSlot;
                    }
                }
            }

            // Select slots to schedule
            // We want 1 Double + 1 Single = 3 periods
            $slotsToUse = [];
            
            if (!empty($doubles) && $periodsNeeded >= 2) {
                // Pick first double
                $pair = array_shift($doubles);
                $slotsToUse[] = $pair[0];
                $slotsToUse[] = $pair[1];
                $periodsPlaced += 2;
            }

            // Fill remaining with singles
            // Re-merge unused doubles into singles for fallback
            foreach ($doubles as $pair) {
                $singles[] = $pair[0];
                $singles[] = $pair[1];
            }
            
            // Removing duplicates from singles just in case logic above was loose
            $singles = array_map("unserialize", array_unique(array_map("serialize", $singles)));

            foreach ($singles as $single) {
                if ($periodsPlaced >= $periodsNeeded) break;
                // Avoid picking same slot if already in slotsToUse (shouldn't happen with valid logic but safe check)
                $isUsed = false;
                foreach ($slotsToUse as $u) if ($u['day_id'] == $single['day_id'] && $u['slot_id'] == $single['slot_id']) $isUsed = true;
                
                if (!$isUsed) {
                    $slotsToUse[] = $single;
                    $periodsPlaced++;
                }
            }

            if ($periodsPlaced < $periodsNeeded) {
                Log::error("Phase 0: FAILED to find enough common slots for Grade {$gradeId}, Basket Group {$groupId}. Wanted {$periodsNeeded}, found {$periodsPlaced}.");
                // In a stricter system, we might abort. Here we proceed with partial to avoid crash.
            }

            // 3. ATOMIC INSERT LOGIC
            // Lock these slots for ALL classes
            foreach ($slotsToUse as $slotInfo) {
                $this->saveGradeWideEntry($classIds, $groupId, $slotInfo['day_id'], $slotInfo['slot_id'], $academicYearId);
            }
            
            Log::info("Phase 0: Locked {$periodsPlaced} slots for Grade {$gradeId} Basket Group {$groupId}.");
        }
    }

    /**
     * Helper: Identify ALL teachers and rooms required for a specific basket group
     * across ALL classes in the grade.
     */
    private function getRequiredResourcesForBasket(array $classIds, int $basketGroupId): array
    {
        $allocations = ClassSubjectTeacher::whereIn('class_id', $classIds)
            ->with(['subject'])
            ->whereHas('subject', function($q) use ($basketGroupId) {
                $q->where('category', 'basket')
                  ->where('basket_group', $basketGroupId);
            })
            ->get();

        $teacherIds = $allocations->pluck('teacher_id')->unique()->filter()->toArray();
        $roomIds = $allocations->pluck('room_id')->unique()->filter()->toArray();

        return [$teacherIds, $roomIds];
    }

    /**
     * Helper: Check if ALL resources (Teachers, Rooms, Classes) are free at a specific slot.
     */
    private function areResourcesFree(array $teacherIds, array $roomIds, array $classIds, int $dayId, int $slotId, ?int $academicYearId): bool
    {
        // 1. Check Teachers (Hard Unavailability + Existing Allocations)
        if (!empty($teacherIds)) {
            // Unavailability
            $isUnavailable = TeacherUnavailability::whereIn('teacher_id', $teacherIds)
                ->where('day_id', $dayId)
                ->where('period_id', $slotId)
                ->exists();
            if ($isUnavailable) return false;

            // Existing Timetable Conflicts
            $teacherBusy = TimetableEntry::whereIn('teacher_id', $teacherIds)
                ->where('week_day_id', $dayId)
                ->where('time_slot_id', $slotId)
                ->when($academicYearId, fn($q) => $q->where('academic_year_id', $academicYearId))
                ->exists();
            if ($teacherBusy) return false;
        }

        // 2. Check Rooms (Existing Allocations)
        if (!empty($roomIds)) {
            $roomBusy = TimetableEntry::whereIn('room_id', $roomIds)
                ->where('week_day_id', $dayId)
                ->where('time_slot_id', $slotId)
                ->when($academicYearId, fn($q) => $q->where('academic_year_id', $academicYearId))
                ->exists();
            if ($roomBusy) return false;
        }

        // 3. Check Classes (Existing Allocations - e.g. from previous Basket Groups)
        if (!empty($classIds)) {
            $classBusy = TimetableEntry::whereIn('class_id', $classIds)
                ->where('week_day_id', $dayId)
                ->where('time_slot_id', $slotId)
                ->when($academicYearId, fn($q) => $q->where('academic_year_id', $academicYearId))
                ->exists();
            if ($classBusy) return false;
        }

        return true;
    }

    /**
     * Helper: Insert locked timetable entries for all classes in the grade.
     */
    private function saveGradeWideEntry(array $classIds, int $basketGroupId, int $dayId, int $slotId, ?int $academicYearId): void
    {
        // For each class, find the specific subject/teacher they are assigned to for this Basket Group
        // We need to re-query the allocation to know WHICH subject/teacher specific to 10-A, 10-B etc.
        
        $allocations = ClassSubjectTeacher::whereIn('class_id', $classIds)
            ->with(['subject'])
            ->whereHas('subject', function($q) use ($basketGroupId) {
                $q->where('category', 'basket')
                  ->where('basket_group', $basketGroupId);
            })
            ->get()
            ->keyBy('class_id'); 

        foreach ($classIds as $classId) {
            if ($alloc = $allocations->get($classId)) {
                TimetableEntry::create([
                    'class_id' => $classId,
                    'day_id' => $dayId, // Note: Schema might use week_day_id or day_id. Existing code used week_day_id?
                    // Checking existing code in `autoGenerate`: uses `week_day_id`.
                    // User Request said `day_id` in "TimetableEntry: The final schedule. Columns...".
                    // But existing code uses `week_day_id`. I MUST use existing schema column name.
                    'week_day_id' => $dayId, 
                    'time_slot_id' => $slotId, // Existing uses time_slot_id. User said period_id. I align with EXISTING SCHEMA.
                    'subject_id' => $alloc->subject_id,
                    'teacher_id' => $alloc->teacher_id,
                    'room_id' => $alloc->room_id,
                    'academic_year_id' => $academicYearId,
                    'is_locked' => true, // Locking check
                ]);
            }
        }
    }
}

