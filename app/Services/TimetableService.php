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
    public function autoGenerate(int $classId, array $subjectPeriods = [], ?int $academicYearId = null): array
    {
        $allocatedCount = 0;
        $errors = [];

        // 1. Get Allocations
        $allocations = ClassSubjectTeacher::where('class_id', $classId)
            ->with(['subject', 'teacher'])
            ->get();

        if ($allocations->isEmpty()) {
            return ['success' => false, 'message' => 'No subjects allocated to this class. Go to Allocation Matrix first.'];
        }

        // 2. Get Available Grid (Working Days & Slots)
        $days = WeekDay::where('is_working_day', true)->orderBy('day_number')->get();
        $slots = TimeSlot::where('is_break', false)->orderBy('slot_number')->get();

        // 3. Shuffle positions
        $gridPositions = [];
        foreach ($days as $day) {
            foreach ($slots as $slot) {
                // Prioritize finding random slots
                $gridPositions[] = ['day_id' => $day->id, 'slot_id' => $slot->id];
            }
        }
        shuffle($gridPositions); 

        // 4. Counts
        $placementCounts = []; 
        foreach ($allocations as $alloc) {
            $placementCounts[$alloc->id] = 0;
        }

        foreach ($gridPositions as $pos) {
            $weekDayId = $pos['day_id'];
            $timeSlotId = $pos['slot_id'];
            
            // Check if slot is already occupied for THIS class
            $occupied = TimetableEntry::where('class_id', $classId)
                ->where('time_slot_id', $timeSlotId)
                ->where('week_day_id', $weekDayId)
                ->exists();
                
            if ($occupied) continue;

            // Try to find a subject to place
            foreach ($allocations as $allocation) {
                // Determine Limit: Use frontend input OR default 5
                $limit = $subjectPeriods[$allocation->id] ?? 5;

                // If max periods reached, skip
                if ($placementCounts[$allocation->id] >= $limit) continue;

                // Check Conflicts
                $conflict = $this->checkConflicts(
                    $classId, 
                    $allocation->teacher_id, 
                    $timeSlotId, 
                    $weekDayId, 
                    $academicYearId
                );

                if (!$conflict) {
                    // Place it!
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
                    break; // Move to next grid position
                }
            }
        }

        return [
            'success' => true, 
            'message' => "Generated $allocatedCount slots based on your preferences.",
            'details' => $placementCounts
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
     * Get the timetable grid for a class.
     */
    public function getTimetableForClass(int $classId): array
    {
        $days = WeekDay::where('is_working_day', true)->orderBy('day_number')->get();
        $slots = TimeSlot::orderBy('slot_number')->get();
        
        $entries = TimetableEntry::where('class_id', $classId)
            ->with(['subject', 'teacher'])
            ->get();
        
        // Fetch allocations (class_subject_teachers)
        $allocations = ClassSubjectTeacher::where('class_id', $classId)
            ->with(['subject', 'teacher'])
            ->get();

        // Enrich with period counts from Grade settings
        $schoolClass = \App\Models\SchoolClass::with('grade.subjects')->find($classId);
        $gradeSubjects = $schoolClass ? $schoolClass->grade->subjects->keyBy('id') : collect();

        $allocations->transform(function ($alloc) use ($gradeSubjects) {
            $subject = $gradeSubjects->get($alloc->subject_id);
            $alloc->saved_periods = $subject ? $subject->pivot->periods_per_week : null;
            return $alloc;
        });

        // Map entries for easy frontend lookup: entries[dayId][slotId]
        $mappedEntries = [];
        foreach ($entries as $entry) {
            $mappedEntries[$entry->week_day_id][$entry->time_slot_id] = [
                'id' => $entry->id,
                'subject_name' => optional($entry->subject)->name,
                'subject_color' => optional($entry->subject)->color,
                'teacher_name' => optional($entry->teacher)->name,
            ];
        }

        return [
            'days' => $days,
            'slots' => $slots,
            'timetable' => $mappedEntries,
            'allocations' => $allocations // Now includes saved_periods
        ];
    }
}
