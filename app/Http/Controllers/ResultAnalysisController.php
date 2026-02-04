<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Inertia\Inertia;

class ResultAnalysisController extends Controller
{
    public function index()
    {
        return Inertia::render('ResultAnalysis/Index');
    }

    /**
     * Parse uploaded CSV/Excel file and store data in session.
     * Returns headers and preview rows for column mapping step.
     */
    public function upload(Request $request)
    {
        $request->validate([
            'file' => 'required|file|mimes:csv,txt|max:10240',
            'exam_type' => 'required|in:ol,al',
        ]);

        try {
            $content = file_get_contents($request->file('file')->getRealPath());
            // Handle BOM and normalize line endings
            $content = preg_replace('/^\xEF\xBB\xBF/', '', $content);
            $content = str_replace(["\r\n", "\r"], "\n", $content);
            $lines = array_filter(explode("\n", $content), fn($l) => trim($l) !== '');

            if (count($lines) < 2) {
                return response()->json(['error' => 'File must have at least a header row and one data row.'], 422);
            }

            $headers = array_map('trim', str_getcsv($lines[0]));

            // Parse all data rows as associative arrays
            $allData = [];
            for ($i = 1; $i < count($lines); $i++) {
                $row = str_getcsv($lines[$i]);
                while (count($row) < count($headers)) $row[] = '';
                $allData[] = array_combine($headers, array_map('trim', $row));
            }

            // Store in session for the analyze step
            session(['result_analysis_data' => $allData, 'result_analysis_type' => $request->exam_type]);

            return response()->json([
                'headers' => $headers,
                'preview' => array_slice($allData, 0, 5),
                'total_rows' => count($allData),
            ]);
        } catch (\Exception $e) {
            return response()->json(['error' => 'Failed to parse file: ' . $e->getMessage()], 422);
        }
    }

    /**
     * Perform analysis based on column mapping and exam type.
     * Data is read from session (stored during upload step).
     */
    public function analyze(Request $request)
    {
        $request->validate([
            'column_mapping' => 'required|array',
            'column_mapping.index_number' => 'required|string',
            'column_mapping.subjects' => 'required|array|min:1',
            'exam_type' => 'required|in:ol,al',
        ]);

        $data = session('result_analysis_data');
        if (!$data) {
            return response()->json(['error' => 'No uploaded data. Please upload the file again.'], 422);
        }

        $mapping = $request->column_mapping;
        $examType = $request->exam_type;
        $indexCol = $mapping['index_number'];
        $nameCol = $mapping['name'] ?? null;
        $subjectCols = $mapping['subjects'];

        // Parse students from raw data
        $students = [];
        foreach ($data as $row) {
            $indexNumber = trim($row[$indexCol] ?? '');
            if (empty($indexNumber)) continue;

            $student = [
                'index_number' => $indexNumber,
                'name' => $nameCol ? trim($row[$nameCol] ?? '') : '',
                'subjects' => [],
            ];

            foreach ($subjectCols as $subCol) {
                $grade = strtoupper(trim($row[$subCol] ?? ''));
                if (in_array($grade, ['A', 'B', 'C', 'S', 'W', 'F', 'AB'])) {
                    $student['subjects'][$subCol] = $grade;
                }
            }

            $students[] = $student;
        }

        // Clear session data after use
        session()->forget(['result_analysis_data', 'result_analysis_type']);

        if ($examType === 'al') {
            return response()->json($this->analyzeAL($students, $subjectCols));
        }
        return response()->json($this->analyzeOL($students, $subjectCols));
    }

    // ─── O/L Analysis ────────────────────────────────────────────

    private function analyzeOL(array $students, array $subjectCols): array
    {
        $results = [];
        foreach ($students as $student) {
            $s6Count = 0; // S grade or above (A, B, C, S) — for university entrance (6 subjects)
            $c3Count = 0; // C grade or above (A, B, C)   — for selected degree programs (3 subjects)

            foreach ($student['subjects'] as $grade) {
                if (in_array($grade, ['A', 'B', 'C', 'S'])) $s6Count++;
                if (in_array($grade, ['A', 'B', 'C'])) $c3Count++;
            }

            $results[] = [
                'index_number'  => $student['index_number'],
                'name'          => $student['name'],
                'subjects'      => $student['subjects'],
                's6'            => $s6Count,
                'c3'            => $c3Count,
                'qualifies_s6'  => $s6Count >= 6,
                'qualifies_c3'  => $c3Count >= 3,
                'total_subjects'=> count($student['subjects']),
            ];
        }

        // Sort: first by s6 desc, then c3 desc
        usort($results, function ($a, $b) {
            if ($a['s6'] !== $b['s6']) return $b['s6'] - $a['s6'];
            return $b['c3'] - $a['c3'];
        });

        // Add rank
        foreach ($results as $i => &$r) {
            $r['rank'] = $i + 1;
        }
        unset($r);

        $totalStudents = count($results);
        $s6Qualifiers = count(array_filter($results, fn($r) => $r['qualifies_s6']));
        $c3Qualifiers = count(array_filter($results, fn($r) => $r['qualifies_c3']));

        return [
            'type' => 'ol',
            'students' => $results,
            'subject_analysis' => $this->buildSubjectAnalysis($students, $subjectCols),
            'summary' => [
                'total_students'  => $totalStudents,
                's6_qualifiers'   => $s6Qualifiers,
                'c3_qualifiers'   => $c3Qualifiers,
                's6_percentage'   => $totalStudents > 0 ? round(($s6Qualifiers / $totalStudents) * 100, 1) : 0,
                'c3_percentage'   => $totalStudents > 0 ? round(($c3Qualifiers / $totalStudents) * 100, 1) : 0,
            ],
        ];
    }

    // ─── A/L Analysis ────────────────────────────────────────────

    private function analyzeAL(array $students, array $subjectCols): array
    {
        // Step 1: Convert grades → approximate marks per subject, build stats
        $subjectMarksMap = [];
        foreach ($subjectCols as $subject) {
            $subjectMarksMap[$subject] = [];
            foreach ($students as $student) {
                $grade = $student['subjects'][$subject] ?? null;
                if ($grade && $grade !== 'AB') {
                    $marks = $this->gradeToMarks($grade);
                    if ($marks !== null) {
                        $subjectMarksMap[$subject][] = $marks;
                    }
                }
            }
        }

        // Step 2: Calculate mean and standard deviation per subject
        $subjectStats = [];
        foreach ($subjectCols as $subject) {
            $marks = $subjectMarksMap[$subject];
            $count = count($marks);
            if ($count > 0) {
                $mean = array_sum($marks) / $count;
                $variance = 0;
                foreach ($marks as $m) {
                    $variance += ($m - $mean) ** 2;
                }
                $stddev = $count > 1 ? sqrt($variance / ($count - 1)) : 0;
                $subjectStats[$subject] = ['mean' => round($mean, 2), 'stddev' => round($stddev, 2), 'count' => $count];
            } else {
                $subjectStats[$subject] = ['mean' => 0, 'stddev' => 0, 'count' => 0];
            }
        }

        // Step 3: Calculate Z-scores for each student
        $results = [];
        foreach ($students as $student) {
            $zScores = [];
            $totalZ = 0;
            $zCount = 0;

            foreach ($subjectCols as $subject) {
                $grade = $student['subjects'][$subject] ?? null;
                if ($grade && $grade !== 'AB') {
                    $marks = $this->gradeToMarks($grade);
                    if ($marks !== null && $subjectStats[$subject]['stddev'] > 0) {
                        $z = ($marks - $subjectStats[$subject]['mean']) / $subjectStats[$subject]['stddev'];
                        $zScores[$subject] = round($z, 2);
                        $totalZ += $z;
                        $zCount++;
                    } elseif ($marks !== null) {
                        $zScores[$subject] = 0.0;
                    } else {
                        $zScores[$subject] = null;
                    }
                } elseif ($grade === 'AB') {
                    $zScores[$subject] = null;
                } else {
                    $zScores[$subject] = null;
                }
            }

            $results[] = [
                'index_number'  => $student['index_number'],
                'name'          => $student['name'],
                'subjects'      => $student['subjects'],
                'z_scores'      => $zScores,
                'avg_z_score'   => $zCount > 0 ? round($totalZ / $zCount, 2) : 0,
                'total_subjects'=> count(array_filter($student['subjects'], fn($g) => $g !== 'AB')),
            ];
        }

        // Step 4: Sort by avg_z_score desc and add rank
        usort($results, fn($a, $b) => $b['avg_z_score'] <=> $a['avg_z_score']);
        foreach ($results as $i => &$r) {
            $r['rank'] = $i + 1;
        }
        unset($r);

        return [
            'type'            => 'al',
            'students'        => $results,
            'subject_analysis'=> $this->buildSubjectAnalysis($students, $subjectCols),
            'subject_stats'   => $subjectStats,
            'summary'         => [
                'total_students' => count($results),
                'top_z_score'    => !empty($results) ? $results[0]['avg_z_score'] : 0,
            ],
        ];
    }

    // ─── Shared Helpers ──────────────────────────────────────────

    private function buildSubjectAnalysis(array $students, array $subjectCols): array
    {
        $analysis = [];
        foreach ($subjectCols as $subject) {
            $grades = [];
            foreach ($students as $student) {
                if (isset($student['subjects'][$subject])) {
                    $grades[] = $student['subjects'][$subject];
                }
            }

            $total = count($grades);
            $passCount = count(array_filter($grades, fn($g) => in_array($g, ['A', 'B', 'C', 'S'])));
            $gradeDist = array_count_values($grades);

            $analysis[] = [
                'subject'           => $subject,
                'total'             => $total,
                'pass_count'        => $passCount,
                'pass_rate'         => $total > 0 ? round(($passCount / $total) * 100, 1) : 0,
                'grade_distribution'=> $gradeDist,
                'a_count'           => $gradeDist['A'] ?? 0,
                'b_count'           => $gradeDist['B'] ?? 0,
                'c_count'           => $gradeDist['C'] ?? 0,
                's_count'           => $gradeDist['S'] ?? 0,
                'w_count'           => ($gradeDist['W'] ?? 0) + ($gradeDist['F'] ?? 0),
            ];
        }

        // Sort by pass_rate descending
        usort($analysis, fn($a, $b) => $b['pass_rate'] <=> $a['pass_rate']);

        return $analysis;
    }

    private function gradeToMarks(string $grade): ?int
    {
        return match($grade) {
            'A'    => 85,
            'B'    => 70,
            'C'    => 60,
            'S'    => 45,
            'W','F'=> 25,
            default=> null,
        };
    }
}
