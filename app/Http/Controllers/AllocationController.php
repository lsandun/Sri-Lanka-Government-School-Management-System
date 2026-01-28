<?php

namespace App\Http\Controllers;

use App\Models\Grade;
use App\Models\Teacher;
use App\Models\Subject;
use App\Models\SchoolClass;
use App\Models\ClassSubjectTeacher;
use App\Models\SystemSetting;
use App\Services\BatchAssignmentService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

class AllocationController extends Controller
{
    public function __construct(
        private BatchAssignmentService $batchService
    ) {}

    public function index()
    {
        return inertia('Allocations/AllocationMatrix'); // Assuming Inertia/Vue
    }

    public function getPageData(): JsonResponse
    {
        $setting = SystemSetting::where('key', 'active_grades')->first();
        $activeGrades = null;

        if ($setting) {
            $value = $setting->value;
            // Handle double-encoding edge cases or legacy string data
            if (is_string($value) && $value !== 'Array') {
                $decoded = json_decode($value, true);
                if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                    $activeGrades = $decoded;
                }
            } elseif (is_array($value)) {
                $activeGrades = $value;
            }
        }
        
        $gradesQuery = Grade::with('classes')->orderBy('level');

        if (!empty($activeGrades) && is_array($activeGrades)) {
            $gradesQuery->whereIn('level', $activeGrades);
        }

        return response()->json([
            'success' => true,
            'data' => [
                'grades' => $gradesQuery->get(),
                'teachers' => Teacher::with('subjects')->orderBy('full_name')->get(),
                'subjects' => Subject::orderBy('name')->get(),
            ]
        ]);
    }

    public function getMatrix(Request $request): JsonResponse
    {
        $matrix = $this->batchService->getAssignmentMatrix($request->grade_id);
        return response()->json(['success' => true, 'data' => $matrix]);
    }

    public function suggestTeachers(Request $request): JsonResponse
    {
        $suggestions = $this->batchService->suggestTeachers($request->subject_id);
        return response()->json(['success' => true, 'data' => $suggestions]);
    }
    
    public function getTeachersForSubject(Request $request): JsonResponse
    {
        $teachers = Teacher::whereHas('subjects', function($q) use ($request) {
            $q->where('subject_id', $request->subject_id);
        })->get();
        return response()->json(['success' => true, 'data' => $teachers]);
    }

    public function assignTeacher(Request $request): JsonResponse
    {
        $this->batchService->assignTeacher(
            $request->class_id, 
            $request->subject_id, 
            $request->teacher_id
        );
        return response()->json(['success' => true]);
    }

    public function removeAssignment(Request $request): JsonResponse
    {
        $this->batchService->removeAssignment($request->class_id, $request->subject_id);
        return response()->json(['success' => true]);
    }

    public function batchAssignToClasses(Request $request): JsonResponse
    {
        $this->batchService->batchAssignToClasses(
            $request->teacher_id,
            $request->subject_id,
            $request->class_ids
        );
        return response()->json(['success' => true]);
    }
    
    public function batchAssignToGrade(Request $request): JsonResponse
    {
        $this->batchService->batchAssignToGrade(
            $request->grade_id,
            $request->assignments // Expected format: { subject_id: teacher_id }
        );
        return response()->json(['success' => true]);
    }
    
    public function autoAssignGrade(Request $request): JsonResponse
    {
        $result = $this->batchService->autoAssignGrade($request->grade_id);
        return response()->json([
            'success' => true, 
            'message' => "Automatically assigned {$result['assigned']} slots."
        ]);
    }

    public function clearGrade(Request $request): JsonResponse
    {
        $this->batchService->clearGradeAssignments($request->grade_id);
        return response()->json([
            'success' => true,
            'message' => 'All assignments for this grade have been cleared.'
        ]);
    }

    public function addSubjectToGrade(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'subject_name' => 'required|string|max:255',
            'grade_id' => 'required|exists:grades,id',
        ]);

        // Find or Create Subject
        $subject = Subject::firstOrCreate(['name' => $validated['subject_name']]);

        // Attach to Grade if not already attached
        $grade = Grade::findOrFail($validated['grade_id']);
        $grade->subjects()->syncWithoutDetaching([$subject->id]);

        return response()->json([
            'success' => true,
            'subject' => $subject,
            'message' => "Subject '{$subject->name}' added to Grade {$grade->level}."
        ]);
    }

    public function removeSubjectFromGrade(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'subject_id' => 'required|exists:subjects,id',
            'grade_id' => 'required|exists:grades,id',
        ]);

        $grade = Grade::with('classes')->findOrFail($validated['grade_id']);
        $subject = Subject::findOrFail($validated['subject_id']);

        // Get all class IDs for this grade
        $classIds = $grade->classes->pluck('id')->toArray();

        // Remove all allocations for this subject in this grade's classes
        ClassSubjectTeacher::where('subject_id', $validated['subject_id'])
            ->whereIn('class_id', $classIds)
            ->delete();

        // Remove all timetable entries for this subject in this grade's classes
        \App\Models\TimetableEntry::where('subject_id', $validated['subject_id'])
            ->whereIn('class_id', $classIds)
            ->delete();

        // Detach subject from grade
        $grade->subjects()->detach($validated['subject_id']);

        return response()->json([
            'success' => true,
            'message' => "Subject '{$subject->name}' removed from Grade {$grade->level}. All related allocations and timetable entries have been deleted."
        ]);
    }

    // --- Class Management ---

    public function storeClass(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'grade_id' => 'required|exists:grades,id',
            'name' => 'required|string|max:50',
        ]);

        SchoolClass::create($validated);
        return response()->json(['success' => true]);
    }

    public function updateClassName(Request $request, $id): JsonResponse
    {
        $validated = $request->validate(['name' => 'required|string|max:50']);
        $class = SchoolClass::findOrFail($id);
        $class->update($validated);
        return response()->json(['success' => true]);
    }

    public function deleteClass($id): JsonResponse
    {
        $class = SchoolClass::findOrFail($id);
        $class->delete();
        return response()->json(['success' => true]);
    }
}
