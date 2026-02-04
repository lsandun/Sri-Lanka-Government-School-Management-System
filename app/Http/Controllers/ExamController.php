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

        // ─── O/L: S6 and C3 calculations ─────────────────────────
        $olSummary = null;
        if ($exam->type === 'ol') {
            $s6Total = 0;
            $c3Total = 0;

            $studentResults = $studentResults->map(function ($sr) use (&$s6Total, &$c3Total) {
                $s6Count = 0;
                $c3Count = 0;
                foreach ($sr['subjects'] as $sub) {
                    $grade = $sub['grade'];
                    if (in_array($grade, ['A', 'B', 'C', 'S'])) $s6Count++;
                    if (in_array($grade, ['A', 'B', 'C'])) $c3Count++;
                }
                $sr['s6'] = $s6Count;
                $sr['c3'] = $c3Count;
                $sr['qualifies_s6'] = $s6Count >= 6;
                $sr['qualifies_c3'] = $c3Count >= 3;
                if ($s6Count >= 6) $s6Total++;
                if ($c3Count >= 3) $c3Total++;
                return $sr;
            });

            $totalStudents = $studentResults->count();
            $olSummary = [
                's6_qualifiers'  => $s6Total,
                'c3_qualifiers'  => $c3Total,
                'total_students' => $totalStudents,
                's6_percentage'  => $totalStudents > 0 ? round(($s6Total / $totalStudents) * 100, 1) : 0,
                'c3_percentage'  => $totalStudents > 0 ? round(($c3Total / $totalStudents) * 100, 1) : 0,
            ];
        }

        // ─── A/L: Z-score calculations ───────────────────────────
        $alSubjectStats = null;
        if ($exam->type === 'al') {
            // Build per-subject marks arrays
            $subjectMarksMap = [];
            foreach ($results as $r) {
                if ($r->marks !== null) {
                    $subjectMarksMap[$r->subject][] = (float) $r->marks;
                }
            }

            // Calculate mean & stddev per subject
            $alSubjectStats = [];
            foreach ($subjectMarksMap as $subject => $marks) {
                $count = count($marks);
                $mean = array_sum($marks) / $count;
                $variance = 0;
                foreach ($marks as $m) {
                    $variance += ($m - $mean) ** 2;
                }
                $stddev = $count > 1 ? sqrt($variance / ($count - 1)) : 0;
                $alSubjectStats[$subject] = ['mean' => round($mean, 2), 'stddev' => round($stddev, 2)];
            }

            // Attach Z-scores to each student's subjects
            $studentResults = $studentResults->map(function ($sr) use ($alSubjectStats) {
                $totalZ = 0;
                $zCount = 0;

                $subjects = $sr['subjects']->map(function ($sub) use ($alSubjectStats, &$totalZ, &$zCount) {
                    $subName = $sub['subject'];
                    if ($sub['marks'] !== null && isset($alSubjectStats[$subName]) && $alSubjectStats[$subName]['stddev'] > 0) {
                        $z = ($sub['marks'] - $alSubjectStats[$subName]['mean']) / $alSubjectStats[$subName]['stddev'];
                        $sub['z_score'] = round($z, 2);
                        $totalZ += $z;
                        $zCount++;
                    } else {
                        $sub['z_score'] = null;
                    }
                    return $sub;
                });

                $sr['subjects'] = $subjects;
                $sr['avg_z_score'] = $zCount > 0 ? round($totalZ / $zCount, 2) : 0;
                return $sr;
            })->sortByDesc('avg_z_score')->values();

            // Add rank
            $studentResults = $studentResults->map(function ($sr, $idx) {
                $sr['rank'] = $idx + 1;
                return $sr;
            });
        }

        return Inertia::render('Exams/Show', [
            'exam' => $exam,
            'studentResults' => $studentResults,
            'subjectAnalysis' => $subjectAnalysis,
            'totalStudents' => $studentResults->count(),
            'olSummary' => $olSummary,
            'alSubjectStats' => $alSubjectStats,
        ]);
    }

    public function addResults(Request $request, Exam $exam)
    {
        $request->validate([
            'results' => 'required|array',
            'results.*.student_id' => 'required|exists:students,id',
            'results.*.subject' => 'required|string',
            'results.*.marks' => 'nullable|numeric|min:0|max:100',
            'results.*.grade' => 'nullable|string|in:A,B,C,S,W,F',
            'is_grade_based' => 'boolean',
        ]);

        $isGradeBased = $request->boolean('is_grade_based', false);

        foreach ($request->results as $result) {
            if ($isGradeBased) {
                $grade = $result['grade'] ?? null;
                $marks = $this->gradeToMarks($grade);
            } else {
                $marks = $result['marks'] ?? null;
                $grade = $this->calculateGrade($marks, $exam->type);
            }

            ExamResult::updateOrCreate(
                [
                    'exam_id' => $exam->id,
                    'student_id' => $result['student_id'],
                    'subject' => $result['subject'],
                ],
                [
                    'marks' => $marks,
                    'grade_result' => $grade,
                ]
            );
        }

        return back()->with('success', 'Results saved successfully.');
    }

    public function importResults(Request $request, Exam $exam)
    {
        try {
            $request->validate([
                'file' => 'required|file|mimes:csv,txt',
                'is_grade_based' => 'required',
            ]);

            $isGradeBased = $request->is_grade_based === '1';

            $file = $request->file('file');
            $content = file_get_contents($file->getRealPath());

            $content = preg_replace('/^\xEF\xBB\xBF/', '', $content);
            $content = str_replace(["\r\n", "\r"], "\n", $content);
            $lines = array_filter(explode("\n", $content), fn($l) => trim($l));

            if (count($lines) < 2) {
                return response()->json(['success' => false, 'message' => 'CSV must have at least a header row and one data row.']);
            }

            $headers = str_getcsv($lines[0]);
            $headers = array_map('trim', $headers);

            // Find index number column
            $indexCol = null;
            foreach ($headers as $i => $h) {
                $headerLower = strtolower($h);
                if (str_contains($headerLower, 'index') ||
                    str_contains($headerLower, 'admission') ||
                    str_contains($headerLower, 'student id') ||
                    str_contains($headerLower, 'reg') ||
                    $headerLower === 'no' || $headerLower === 'no.') {
                    $indexCol = $i;
                    break;
                }
            }

            // Also skip "Name" column if present
            $nameCol = null;
            foreach ($headers as $i => $h) {
                $headerLower = strtolower($h);
                if (str_contains($headerLower, 'name')) {
                    $nameCol = $i;
                    break;
                }
            }

            if ($indexCol === null) {
                return response()->json(['success' => false, 'message' => 'Could not find Index Number column. Please include a column with "Index", "Admission No", "Student ID", or "Reg" in the header.']);
            }

            $imported = 0;
            $errors = [];

            for ($i = 1; $i < count($lines); $i++) {
                $row = str_getcsv($lines[$i]);
                if (count($row) < 2) continue;

                while (count($row) < count($headers)) {
                    $row[] = '';
                }

                $indexNumber = trim($row[$indexCol]);
                if (empty($indexNumber)) continue;

                $student = Student::where('index_number', $indexNumber)->first();

                if (!$student) {
                    $errors[] = "Student not found: {$indexNumber}";
                    continue;
                }

                foreach ($headers as $j => $header) {
                    if ($j === $indexCol || $j === $nameCol) continue;

                    $subject = trim($header);
                    if (empty($subject)) continue;

                    $value = trim($row[$j] ?? '');

                    if (empty($value) || $value === '-' || $value === '*') continue;

                    if ($isGradeBased) {
                        $normalizedValue = strtoupper(trim($value));

                        if ($normalizedValue === 'AB') {
                            ExamResult::updateOrCreate(
                                ['exam_id' => $exam->id, 'student_id' => $student->id, 'subject' => $subject],
                                ['marks' => null, 'grade_result' => 'AB']
                            );
                            $imported++;
                            continue;
                        }

                        if (in_array($normalizedValue, ['A', 'B', 'C', 'S', 'W', 'F'])) {
                            $grade = $normalizedValue;
                            $marks = $this->gradeToMarks($grade);
                        } else {
                            continue;
                        }
                    } else {
                        if (!is_numeric($value)) {
                            $value = str_replace(',', '.', $value);
                            if (!is_numeric($value)) continue;
                        }
                        $marks = floatval($value);
                        $grade = $this->calculateGrade($marks, $exam->type);
                    }

                    ExamResult::updateOrCreate(
                        [
                            'exam_id' => $exam->id,
                            'student_id' => $student->id,
                            'subject' => $subject,
                        ],
                        [
                            'marks' => $marks,
                            'grade_result' => $grade,
                        ]
                    );
                    $imported++;
                }
            }

            $errorMsg = count($errors) > 0 ? " (" . count($errors) . " students not found)" : "";

            return response()->json([
                'success' => true,
                'imported' => $imported,
                'errors' => $errors,
                'message' => "Successfully imported {$imported} results.{$errorMsg}",
            ]);
        } catch (\Exception $e) {
            \Log::error('Result import error: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Import failed: ' . $e->getMessage(),
            ]);
        }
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
            if ($marks >= 75) return 'A';
            if ($marks >= 65) return 'B';
            if ($marks >= 55) return 'C';
            if ($marks >= 35) return 'S';
            return 'W';
        }

        if ($marks >= 75) return 'A';
        if ($marks >= 65) return 'B';
        if ($marks >= 55) return 'C';
        if ($marks >= 35) return 'S';
        return 'F';
    }

    private function gradeToMarks($grade)
    {
        return match ($grade) {
            'A' => 85,
            'B' => 70,
            'C' => 60,
            'S' => 45,
            'W', 'F' => 25,
            default => null,
        };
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

        return Subject::whereIn('category', ['core', 'basket_1', 'basket_2', 'basket_3'])
            ->pluck('name')->toArray();
    }

    public function exportPdf(Exam $exam, Request $request)
    {
        $results = ExamResult::where('exam_id', $exam->id)
            ->with('student')
            ->get();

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

        $subjects = $results->pluck('subject')->unique()->sort()->values()->toArray();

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

        $overallAverage = count($studentResults) > 0
            ? round(collect($studentResults)->avg('average'), 1)
            : 0;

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

        if (count($subjects) > 6) {
            $pdf->setPaper('a4', 'landscape');
        }

        $filename = str_replace(' ', '-', strtolower($exam->name)) . '-results.pdf';
        return $pdf->download($filename);
    }
}
