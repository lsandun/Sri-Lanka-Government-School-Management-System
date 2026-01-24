<?php

namespace App\Services;

use App\Models\Grade;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\ClassSubjectTeacher;
use App\Models\SchoolClass;
use Illuminate\Support\Collection;

class BatchAssignmentService
{
    /**
     * getAssignmentMatrix(gradeId): Fetch all classes for a grade and all subjects, then map current assignments.
     */
    public function getAssignmentMatrix(int $gradeId): array
    {
        $grade = Grade::with(['classes', 'subjects'])->findOrFail($gradeId);
        
        // Fetch existing assignments for this grade's classes
        $classIds = $grade->classes->pluck('id');
        $assignments = ClassSubjectTeacher::whereIn('class_id', $classIds)
            ->with(['teacher']) // Eager load teacher
            ->get();

        // Structure the matrix
        // Rows: Subjects
        // Columns: Classes
        // Cell: Assigned Teacher(s)

        $matrix = [];

        foreach ($grade->subjects as $subject) {
            $row = [
                'subject_id' => $subject->id,
                'subject_name' => $subject->name,
                'subject_code' => $subject->code,
                'color' => $subject->color,
                'allocations' => [] // Keyed by class_id
            ];

            foreach ($grade->classes as $class) {
                // Find assignment for this class & subject
                $assignment = $assignments->where('class_id', $class->id)
                                          ->where('subject_id', $subject->id)
                                          ->first();

                $row['allocations'][$class->id] = $assignment ? [
                    'teacher_id' => $assignment->teacher_id,
                    'teacher_name' => $assignment->teacher->full_name ?? 'Unknown', // Handle robustly
                    'assignment_id' => $assignment->id
                ] : null;
            }

            $matrix[] = $row;
        }

        return [
            'grade' => $grade->name,
            'classes' => $grade->classes->map(fn($c) => ['id' => $c->id, 'name' => $c->name]),
            'matrix' => $matrix
        ];
    }

    /**
     * suggestTeachers(subjectId): Return teachers qualified for a subject, sorted by lowest workload (Availability).
     */
    public function suggestTeachers(int $subjectId): Collection
    {
        // 1. Get teachers who have this subject in their qualifications
        // STRICT FILTER: Only teachers linked to this subject in teacher_subject table
        return Teacher::whereHas('subjects', function($query) use ($subjectId) {
            $query->where('subjects.id', $subjectId);
        })
        ->withCount('classSubjectTeachers') // Calculate workload (Allocated Classes)
        ->get()
        ->sortBy(function($teacher) {
             // Custom sort: Primary key is workload (asc), Secondary is ID (implied stability)
             return $teacher->class_subject_teachers_count; 
        })
        ->map(function($teacher) {
            return [
                'id' => $teacher->id,
                'name' => $teacher->full_name, // Or name with title
                'workload' => $teacher->class_subject_teachers_count,
                 // Add logic here if we need to check max_periods limits
                'is_overloaded' => $teacher->class_subject_teachers_count >= 40, // Assuming 40 cap for now
                'score' => 100 - ($teacher->class_subject_teachers_count * 2) // Fake score for UI
            ];
        })
        ->take(5) // Limit to top 5 recommendations
        ->values(); // Reset keys after sort
    }

    /**
     * batchAssignToClasses(...): Loop through class IDs and assign the teacher.
     */
    public function batchAssignToClasses(int $teacherId, int $subjectId, array $classIds, ?int $academicYearId = null): void
    {
        foreach ($classIds as $classId) {
            // Update or Create the assignment
            // We use updateOrCreate to handle re-assignment easily
            ClassSubjectTeacher::updateOrCreate(
                [
                    'class_id' => $classId,
                    'subject_id' => $subjectId,
                    'academic_year_id' => $academicYearId 
                ],
                [
                    'teacher_id' => $teacherId
                ]
            );
        }
    }

    /**
     * assignTeacher(...): Assign a single teacher to a class/subject.
     */
    public function assignTeacher(int $classId, int $subjectId, int $teacherId, ?int $academicYearId = null): void
    {
        ClassSubjectTeacher::updateOrCreate(
            [
                'class_id' => $classId,
                'subject_id' => $subjectId,
                'academic_year_id' => $academicYearId
            ],
            [
                'teacher_id' => $teacherId
            ]
        );
    }

    /**
     * removeAssignment(...): Remove an assignment.
     */
    public function removeAssignment(int $classId, int $subjectId, ?int $academicYearId = null): void
    {
        ClassSubjectTeacher::where('class_id', $classId)
            ->where('subject_id', $subjectId)
            ->where('academic_year_id', $academicYearId)
            ->delete();
    }

    /**
     * Auto-assign teachers to empty slots in a grade with SEQUENTIAL LOAD BALANCING.
     */
    public function autoAssignGrade(int $gradeId): array
    {
        $matrixData = $this->getAssignmentMatrix($gradeId);
        $assignedCount = 0;

        // TRACKING: Maintain a local map of teacher_id => current_workload
        // This is crucial because the database query won't reflect changes made in this transaction
        // until we commit, and we want to balance load dynamically.
        $teacherWorkloads = Teacher::withCount('classSubjectTeachers')
            ->pluck('class_subject_teachers_count', 'id')
            ->toArray();

        // CACHE: Pre-fetch suggestions for all subjects to avoid dozens of queries
        // But we need to filter them manually in the loop
        // Optimization: Just query per subject for now to keep code simple, 
        // but sorting will rely on our local $teacherWorkloads map.

        foreach ($matrixData['matrix'] as $row) {
            $subjectId = $row['subject_id'];
            
            // Get candidates (raw collection)
            $candidates = $this->suggestTeachers($subjectId); // This gives us initial list
            
            if ($candidates->isEmpty()) continue;

            foreach ($matrixData['classes'] as $cls) {
                $classId = $cls['id'];

                // Assign only if empty
                if (empty($row['allocations'][$classId])) {
                    
                    // 1. FRESH SORT based on LOCAL workloads
                    $bestCandidate = $candidates->sortBy(function($candidate) use ($teacherWorkloads) {
                        $currentLoad = $teacherWorkloads[$candidate['id']] ?? 0;
                        $isPrimary = $candidate['is_primary_for_subject'] ?? 0; // Use null coalescing to be safe
                        // Sort by: Workload (ASC) -> IsPrimary (DESC) -> Random (Method argument stability)
                        return $currentLoad - ($isPrimary * 1000); 
                    })->first();

                    if ($bestCandidate) {
                        $teacherId = $bestCandidate['id'];

                        // 2. Perform Assignment
                        $this->assignTeacher($classId, $subjectId, $teacherId);
                        $assignedCount++;

                        // 3. UPDATE LOCAL WORKLOAD for next iteration
                        if (!isset($teacherWorkloads[$teacherId])) {
                            $teacherWorkloads[$teacherId] = 0;
                        }
                        $teacherWorkloads[$teacherId]++;
                    }
                }
            }
        }

        return ['assigned' => $assignedCount];
    }

    /**
     * clearGradeAssignments(gradeId): Delete all assignments for a grade.
     */
    public function clearGradeAssignments(int $gradeId): void
    {
        $grade = Grade::with('classes')->findOrFail($gradeId);
        $classIds = $grade->classes->pluck('id');

        ClassSubjectTeacher::whereIn('class_id', $classIds)->delete();
    }

    /**
     * batchAssignToGrade(...): Assign a teacher to all classes in a grade for a specific subject.
     * Expected format for $assignments: { subject_id => teacher_id }
     */
    public function batchAssignToGrade(int $gradeId, array $assignments, ?int $academicYearId = null): void
    {
        $grade = Grade::with('classes')->findOrFail($gradeId);

        foreach ($assignments as $assignment) {
            $subjectId = $assignment['subject_id'];
            $teacherId = $assignment['teacher_id'];

            foreach ($grade->classes as $class) {
                $this->assignTeacher($class->id, $subjectId, $teacherId, $academicYearId);
            }
        }
    }
}
