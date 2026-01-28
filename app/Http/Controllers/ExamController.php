<?php

namespace App\Http\Controllers;

use App\Models\Exam;
use App\Models\ExamResult;
use App\Models\Student;
use App\Models\Subject;
use Illuminate\Http\Request;
use Inertia\Inertia;

class ExamController extends Controller
{
    public function index(Request $request)
    {
        $query = Exam::withCount('results');

        if ($request->filled('type')) {
            $query->where('type', $request->type);
        }
        if ($request->filled('year')) {
            $query->where('year', $request->year);
        }

        return Inertia::render('Exams/Index', [
            'exams' => $query->orderByDesc('year')->orderByDesc('id')->paginate(15)->withQueryString(),
            'filters' => $request->only(['type', 'year']),
            'availableYears' => Exam::distinct()->pluck('year')->sort()->values(),
        ]);
    }

    public function create()
    {
        return Inertia::render('Exams/Create');
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'type' => 'required|in:term,ol,al',
            'year' => 'required|integer|min:2000|max:2100',
            'term' => 'nullable|integer|min:1|max:3',
            'grade' => 'nullable|string',
        ]);

        Exam::create($validated);

        return redirect()->route('exams.index')->with('success', 'Exam created successfully.');
    }

    public function show(Exam $exam, Request $request)
    {
        $results = ExamResult::where('exam_id', $exam->id)
            ->with('student')
            ->get();

        // Group by student for report card view
        $studentResults = $results->groupBy('student_id')->map(function ($group) {
            $student = $group->first()->student;
            $subjects = $group->map(fn($r) => [
                'subject' => $r->subject,
                'marks' => $r->marks,
                'grade' => $r->grade_result,
            ]);
            $totalMarks = $group->sum('marks');
            $average = $group->count() > 0 ? round($totalMarks / $group->count(), 2) : 0;

            return [
                'student' => $student,
                'subjects' => $subjects->values(),
                'total' => $totalMarks,
                'average' => $average,
                'subject_count' => $group->count(),
            ];
        })->sortByDesc('average')->values();

        // Subject-wise analysis
        $subjectAnalysis = $results->groupBy('subject')->map(function ($group, $subject) {
            return [
                'subject' => $subject,
                'count' => $group->count(),
                'average' => round($group->avg('marks'), 2),
                'highest' => $group->max('marks'),
                'lowest' => $group->min('marks'),
                'pass_count' => $group->where('marks', '>=', 35)->count(),
                'pass_rate' => $group->count() > 0 ? round(($group->where('marks', '>=', 35)->count() / $group->count()) * 100, 1) : 0,
                'grade_distribution' => $group->groupBy('grade_result')->map->count()->sortKeys(),
            ];
        })->values();

        return Inertia::render('Exams/Show', [
            'exam' => $exam,
            'studentResults' => $studentResults,
            'subjectAnalysis' => $subjectAnalysis,
            'totalStudents' => $studentResults->count(),
        ]);
    }

    public function addResults(Request $request, Exam $exam)
    {
        $request->validate([
            'results' => 'required|array',
            'results.*.student_id' => 'required|exists:students,id',
            'results.*.subject' => 'required|string',
            'results.*.marks' => 'nullable|numeric|min:0|max:100',
            'results.*.grade_result' => 'nullable|string',
        ]);

        foreach ($request->results as $result) {
            ExamResult::updateOrCreate(
                [
                    'exam_id' => $exam->id,
                    'student_id' => $result['student_id'],
                    'subject' => $result['subject'],
                ],
                [
                    'marks' => $result['marks'] ?? null,
                    'grade_result' => $result['grade_result'] ?? $this->calculateGrade($result['marks'] ?? null, $exam->type),
                ]
            );
        }

        return back()->with('success', 'Results saved successfully.');
    }

    public function enterResults(Exam $exam, Request $request)
    {
        $grade = $request->query('grade');
        $class = $request->query('class');

        $studentsQuery = Student::where('status', 'Active');
        if ($grade) $studentsQuery->where('grade', $grade);
        if ($class) $studentsQuery->where('class', $class);
        $students = $studentsQuery->orderBy('full_name')->get();

        $existingResults = ExamResult::where('exam_id', $exam->id)
            ->whereIn('student_id', $students->pluck('id'))
            ->get()
            ->groupBy('student_id');

        // Determine subjects based on exam type
        $subjects = $this->getSubjectsForExam($exam);

        return Inertia::render('Exams/EnterResults', [
            'exam' => $exam,
            'students' => $students,
            'existingResults' => $existingResults,
            'subjects' => $subjects,
            'filters' => ['grade' => $grade, 'class' => $class],
        ]);
    }

    public function destroy(Exam $exam)
    {
        $exam->delete();
        return redirect()->route('exams.index')->with('success', 'Exam deleted.');
    }

    private function calculateGrade($marks, $type)
    {
        if ($marks === null) return null;

        if ($type === 'ol' || $type === 'al') {
            // Sri Lankan O/L / A/L grading
            if ($marks >= 75) return 'A';
            if ($marks >= 65) return 'B';
            if ($marks >= 55) return 'C';
            if ($marks >= 35) return 'S';
            return 'W';
        }

        // Term exam grading
        if ($marks >= 75) return 'A';
        if ($marks >= 65) return 'B';
        if ($marks >= 55) return 'C';
        if ($marks >= 35) return 'S';
        return 'F';
    }

    private function getSubjectsForExam(Exam $exam)
    {
        if ($exam->type === 'ol') {
            return Subject::whereIn('category', ['core', 'basket_1', 'basket_2', 'basket_3'])
                ->pluck('name')->toArray();
        }

        if ($exam->type === 'al') {
            return Subject::whereIn('category', ['al_science', 'al_arts', 'al_commerce', 'al_common'])
                ->pluck('name')->toArray();
        }

        // Term - core + basket subjects
        return Subject::whereIn('category', ['core', 'basket_1', 'basket_2', 'basket_3'])
            ->pluck('name')->toArray();
    }

    public function exportPdf(Exam $exam, Request $request)
    {
        $results = ExamResult::where('exam_id', $exam->id)
            ->with('student')
            ->get();

        // Group by student for report card view
        $studentResults = $results->groupBy('student_id')->map(function ($group) {
            $student = $group->first()->student;
            $subjects = $group->map(fn($r) => [
                'subject' => $r->subject,
                'marks' => $r->marks,
                'grade' => $r->grade_result,
            ]);
            $totalMarks = $group->sum('marks');
            $average = $group->count() > 0 ? round($totalMarks / $group->count(), 2) : 0;

            return [
                'student' => $student,
                'subjects' => $subjects->values()->toArray(),
                'total' => $totalMarks,
                'average' => $average,
                'subject_count' => $group->count(),
            ];
        })->sortByDesc('average')->values()->toArray();

        // Get unique subjects from results
        $subjects = $results->pluck('subject')->unique()->sort()->values()->toArray();

        // Subject-wise analysis
        $subjectAnalysis = $results->groupBy('subject')->map(function ($group, $subject) {
            return [
                'subject' => $subject,
                'count' => $group->count(),
                'average' => round($group->avg('marks'), 2),
                'highest' => $group->max('marks'),
                'lowest' => $group->min('marks'),
                'pass_count' => $group->where('marks', '>=', 35)->count(),
                'pass_rate' => $group->count() > 0 ? round(($group->where('marks', '>=', 35)->count() / $group->count()) * 100, 1) : 0,
                'grade_distribution' => $group->groupBy('grade_result')->map->count()->sortKeys()->toArray(),
            ];
        })->values()->toArray();

        // Calculate overall average
        $overallAverage = count($studentResults) > 0
            ? round(collect($studentResults)->avg('average'), 1)
            : 0;

        // Fetch Dynamic Settings
        $settings = \App\Models\Setting::all()->pluck('value', 'key');
        $schoolName = $settings['school_name'] ?? 'School Management System';
        $schoolLogo = $settings['school_logo'] ?? null;

        $logoPath = null;
        if ($schoolLogo && file_exists(public_path($schoolLogo))) {
            $logoPath = public_path($schoolLogo);
        }

        $includeAnalysis = $request->boolean('include_analysis', true);

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('pdf.exam-results', [
            'exam' => $exam,
            'studentResults' => $studentResults,
            'subjects' => $subjects,
            'subjectAnalysis' => $subjectAnalysis,
            'overallAverage' => $overallAverage,
            'schoolName' => $schoolName,
            'schoolLogo' => $logoPath,
            'includeAnalysis' => $includeAnalysis,
        ]);

        // Set landscape if many subjects
        if (count($subjects) > 6) {
            $pdf->setPaper('a4', 'landscape');
        }

        $filename = str_replace(' ', '-', strtolower($exam->name)) . '-results.pdf';
        return $pdf->download($filename);
    }
}
