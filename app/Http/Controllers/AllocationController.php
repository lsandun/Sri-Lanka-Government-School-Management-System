<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Inertia\Inertia;
use App\Models\Allocation;

class AllocationController extends Controller
{
    //
    // List of standard subjects for the school
    // Helper to get subjects based on grade and stream
    private function getStandardSubjects($grade, $stream = null)
    {
        $grade = (int)$grade;

        // Primary (1-5)
        if ($grade >= 1 && $grade <= 5) {
            return [
                'Buddhism/Religion', 'Sinhala/Mother Tongue', 'Mathematics', 
                'Environment (ERA)', 'English', 'Creative Activities'
            ];
        }

        // Junior Secondary (6-9)
        if ($grade >= 6 && $grade <= 9) {
            return [
                'Buddhism/Religion', 'Sinhala/Mother Tongue', 'Mathematics', 'Science', 'History', 
                'English', 'Geography', 'Life Skills & Health', 'Civics', 
                'PTS', 'Aesthetic (Art/Music/Dance)'
            ];
        }

        // O/L (10-11)
        if ($grade >= 10 && $grade <= 11) {
            return [
                'Buddhism/Religion', 'Sinhala/Mother Tongue', 'Mathematics', 'Science', 'History', 'English',
                'Group 1 Subject (Commerce/Geo)', 
                'Group 2 Subject (Aesthetic)', 
                'Group 3 Subject (ICT/Health)'
            ];
        }

        // A/L (12-13)
        if ($grade >= 12 && $grade <= 13) {
            // Common A/L Subjects
            $common = ['General English', 'Common General Test', 'GIT'];
            
            switch ($stream) {
                case 'Physical Science':
                    return array_merge($common, ['Combined Mathematics', 'Physics', 'Chemistry', 'ICT']);
                case 'Biological Science':
                    return array_merge($common, ['Biology', 'Physics', 'Chemistry', 'Agricultural Science']);
                case 'Commerce':
                    return array_merge($common, ['Economics', 'Business Studies', 'Accounting', 'ICT']);
                case 'Arts':
                    return array_merge($common, ['Sinhala', 'Geography', 'Political Science', 'Media', 'Logic', 'History']);
                case 'Technology':
                    return array_merge($common, ['Engineering Tech (ET)', 'Biosystems Tech (BST)', 'Science for Tech (SFT)', 'ICT']);
                default:
                    return $common;
            }
        }

        return [];
    }

    public function index()
    {
        return Inertia::render('Allocations/Index', [
            'grades' => array_map('strval', range(1, 13)), // 1 to 13
            'classes' => ['A', 'B', 'C', 'D', 'E', 'F']
        ]);
    }

    public function edit(Request $request)
    {
        $request->validate([
            'grade' => 'required',
            'class_name' => 'required',
            'stream' => 'nullable|string' // Optional, mainly for A/L
        ]);

        $grade = $request->grade;
        $className = $request->class_name;
        $stream = $request->stream;

        // Fetch existing allocations
        $allocations = Allocation::where('grade', $grade)
            ->where('class_name', $className)
            ->get()
            ->keyBy('subject_name');

        // Determine subjects based on Grade logic
        $subjectList = $this->getStandardSubjects($grade, $stream);

        // Map to structure: if already allocated, keep ID, else null
        $subjectsData = collect($subjectList)->map(function ($subject) use ($allocations) {
            return [
                'subject_name' => $subject,
                'teacher_id' => $allocations[$subject]->teacher_id ?? null,
            ];
        });

        // If saved allocations have subjects NOT in the standard list (custom added ones), append them
        $customAllocations = $allocations->reject(function ($alloc) use ($subjectList) {
            return in_array($alloc->subject_name, $subjectList);
        })->map(function ($alloc) {
             return [
                'subject_name' => $alloc->subject_name,
                'teacher_id' => $alloc->teacher_id,
            ];
        })->values();

        // Merge standard and custom
        $finalSubjects = $subjectsData->concat($customAllocations);

        // Fetch all active teachers for dropdown
        $teachers = \App\Models\Teacher::select('id', 'full_name', 'employee_id', 'subject')
            ->withCount('allocations')
            ->orderBy('full_name')
            ->get();

        return Inertia::render('Allocations/Edit', [
            'grade' => $grade,
            'className' => $className,
            'subjects' => $finalSubjects->values()->all(),
            'teachers' => $teachers
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'grade' => 'required',
            'class_name' => 'required',
            'allocations' => 'required|array',
            'allocations.*.subject_name' => 'required|string',
            'allocations.*.teacher_id' => 'nullable|exists:teachers,id',
        ]);

        foreach ($validated['allocations'] as $data) {
            Allocation::updateOrCreate(
                [
                    'grade' => $validated['grade'],
                    'class_name' => $validated['class_name'],
                    'subject_name' => $data['subject_name'],
                ],
                [
                    'teacher_id' => $data['teacher_id']
                ]
            );
        }

        return redirect()->back()->with('success', 'Allocations saved successfully.');
    }
}
