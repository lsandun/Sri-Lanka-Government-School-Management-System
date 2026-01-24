<?php

namespace App\Http\Controllers;

use App\Models\Grade;
use App\Models\Teacher;
use App\Models\Subject;
use App\Models\SchoolClass;
use App\Models\ClassSubjectTeacher;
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
        return response()->json([
            'success' => true,
            'data' => [
                'grades' => Grade::with('classes')->orderBy('level')->get(),
                'teachers' => Teacher::with('subjects')->orderBy('name')->get(),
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
