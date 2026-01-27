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
    public function autoGenerate(int $classId, array $subjectPeriods = [], ?int $academicYearId = null): array
    {
        $attempts = 50; // Increased Retry Cap
        $bestResult = null;
        $maxAllocated = -1;

        // 1. Get Allocations
        $allocations = ClassSubjectTeacher::where('class_id', $classId)
            ->with(['subject', 'teacher'])
            ->get();

        if ($allocations->isEmpty()) {
            return ['success' => false, 'message' => 'No subjects allocated to this class. Go to Allocation Matrix first.'];
        }

        // 2. Optimization: Hardest-First Heuristic
        // Calculate Total Needed Slots & Teacher Global Workload
        $totalNeeded = 0;
        $teacherIds = $allocations->pluck('teacher_id')->unique();
        
        // Count existing entries for these teachers (Global Busy-ness)
        $teacherWorkloads = TimetableEntry::whereIn('teacher_id', $teacherIds)
            ->select('teacher_id', DB::raw('count(*) as total'))
            ->groupBy('teacher_id')
            ->pluck('total', 'teacher_id');

        // Sort Allocations: 
        // 1. Teachers with highest workload (Hardest to find slots)
        // 2. Subjects with most periods (Hardest to fit)
        // 3. Random Shuffle (To maintain variety)
        $allocations = $allocations->map(function ($alloc) use ($subjectPeriods, $teacherWorkloads, &$totalNeeded) {
            $alloc->needed = $subjectPeriods[$alloc->id] ?? 5;
            $alloc->workload = $teacherWorkloads[$alloc->teacher_id] ?? 0;
            $totalNeeded += $alloc->needed;
            return $alloc;
        })->sortByDesc(function ($alloc) {
            // Weighted Sort Score
            return ($alloc->workload * 100) + $alloc->needed; 
        })->values();

        // 3. Retry Loop
        for ($i = 1; $i <= $attempts; $i++) {
            DB::beginTransaction();

            try {
                // Pass the SORTED allocations to the attempt runner
                $result = $this->runGenerationAttempt($classId, $allocations, $academicYearId);
                
                // Success Condition: All needed slots filled
                if ($result['allocated'] >= $totalNeeded) {
                    DB::commit();
                    return [
                        'success' => true,
                        'message' => "Successfully generated timetable (Attempt $i).",
                        'details' => $result['details']
                    ];
                }

                // Track Best Attempt
                if ($result['allocated'] > $maxAllocated) {
                    $maxAllocated = $result['allocated'];
                    $bestResult = $result; 
                }

                DB::rollBack();

            } catch (\Exception $e) {
                DB::rollBack();
            }
        }

        // 4. Fallback: Run the Best Attempt again (or just run one last time with sorted list)
        DB::beginTransaction();
        $finalResult = $this->runGenerationAttempt($classId, $allocations, $academicYearId);
        DB::commit();

        // 5. Generate Status Report
        $report = [];
        $totalAllocated = 0;
        
        foreach ($allocations as $alloc) {
            $requested = $alloc->needed;
            $assigned = $finalResult['details'][$alloc->id] ?? 0;
            $totalAllocated += $assigned;
            $missing = $requested - $assigned;
            
            $status = 'success';
            $reason = null;

            if ($assigned < $requested) {
                $status = 'partial';
                
                // Determine Reason
                // Check if teacher hits weekly limit (e.g. 40)
                // We need to re-query the teacher total load including THIS generation
                 $currentTeacherLoad = TimetableEntry::where('teacher_id', $alloc->teacher_id)->count();
                 // Assuming 40 is max (8 periods * 5 days)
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

        $totalReq = collect($report)->sum('requested');
        $totalAssigned = collect($report)->sum('assigned');
        $percent = $totalReq > 0 ? round(($totalAssigned / $totalReq) * 100) : 100;

        return [
            'success' => true, 
            'results' => [
                'score' => $percent,
                'total_filled' => $totalAssigned,
                'total_slots' => 40,
                'breakdown' => $report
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
        $slots = TimeSlot::where('is_break', false)->orderBy('slot_number')->get();

        // Shuffle Grid Positions (The Random Factor)
        $gridPositions = [];
        foreach ($days as $day) {
            foreach ($slots as $slot) {
                $gridPositions[] = ['day_id' => $day->id, 'slot_id' => $slot->id];
            }
        }
        shuffle($gridPositions); 

        // Counts Map
        $placementCounts = []; 
        foreach ($allocations as $alloc) {
            $placementCounts[$alloc->id] = 0;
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
