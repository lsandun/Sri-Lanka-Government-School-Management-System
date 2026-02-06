<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Inertia\Inertia;

class ResultAnalysisController extends Controller
{
    // ═══════════════════════════════════════════════════════════════
    // Sri Lanka Department of Examinations — Official Subject Codes
    // ═══════════════════════════════════════════════════════════════

    /**
     * GCE O/L Subject Codes
     * Source: Department of Examinations, Sri Lanka (doenets.lk)
     */
    private const OL_SUBJECT_CODES = [
        // ── Religion ──
        '11' => 'Buddhism',
        '12' => 'Hinduism',
        '14' => 'Catholicism',
        '15' => 'Christianity',
        '16' => 'Islam',
        // ── First Language ──
        '21' => 'Sinhala',
        '22' => 'Tamil',
        // ── Core Subjects ──
        '31' => 'English',
        '32' => 'Mathematics',
        '33' => 'History',
        '34' => 'Science',
        // ── Category II: Aesthetic Subjects ──
        '40' => 'Oriental Music',
        '41' => 'Western Music',
        '42' => 'Carnatic Music',
        '43' => 'Art',
        '44' => 'Oriental Dance',
        '45' => 'Bharata Dance',
        '46' => 'Appreciation of English Literary Texts',
        '47' => 'Appreciation of Sinhala Literary Texts',
        '48' => 'Appreciation of Tamil Literary Texts',
        '49' => 'Appreciation of Arabic Literary Texts',
        '50' => 'Drama & Theatre (Sinhala)',
        '51' => 'Drama & Theatre (Tamil)',
        '52' => 'Drama & Theatre (English)',
        // ── Category I: Academic/Elective Subjects ──
        '60' => 'Business & Accounting Studies',
        '61' => 'Geography',
        '62' => 'Civic Education',
        '63' => 'Entrepreneurship Studies',
        '64' => 'Second Language - Sinhala',
        '65' => 'Second Language - Tamil',
        '66' => 'Pali',
        '67' => 'Sanskrit',
        '68' => 'French',
        '69' => 'German',
        '70' => 'Hindi',
        '71' => 'Japanese',
        '72' => 'Arabic',
        '73' => 'Korean',
        '74' => 'Chinese',
        '75' => 'Russian',
        // ── Category III: Technical/Practical Subjects ──
        '80' => 'Information & Communication Technology',
        '81' => 'Agriculture & Food Technology',
        '82' => 'Aquatic Bioresources Technology',
        '84' => 'Art & Crafts',
        '85' => 'Home Economics',
        '86' => 'Health & Physical Education',
        '87' => 'Communication & Media Studies',
        '88' => 'Design & Construction Technology',
        '89' => 'Design & Mechanical Technology',
        '90' => 'Design, Electrical & Electronic Technology',
        '92' => 'Electronic Writing & Shorthand (Sinhala)',
        '93' => 'Electronic Writing & Shorthand (Tamil)',
        '94' => 'Electronic Writing & Shorthand (English)',
    ];

    /**
     * GCE A/L Subject Codes
     * Source: Department of Examinations, Sri Lanka (doenets.lk)
     */
    private const AL_SUBJECT_CODES = [
        // ── Science Stream ──
        '01' => 'Physics',
        '02' => 'Chemistry',
        '03' => 'Mathematics',
        '04' => 'Applied Mathematics',
        '05' => 'Zoology',
        '06' => 'Botany',
        '07' => 'Higher Mathematics',
        '08' => 'Agricultural Science',
        '09' => 'Biology',
        '10' => 'Combined Mathematics',
        '11' => 'Higher Mathematics',
        // ── Common Subjects ──
        '12' => 'Common General Test',
        '13' => 'General English',
        // ── Technology Stream ──
        '14' => 'Science for Technology',
        '15' => 'Engineering Technology',
        '16' => 'Electrical, Electronic & Information Technology',
        '17' => 'Mechanical Technology',
        '18' => 'Construction Technology',
        '19' => 'Bio Resource Technology',
        '20' => 'Information & Communication Technology',
        // ── Arts / Social Science Stream ──
        '21' => 'Economics',
        '22' => 'Geography',
        '23' => 'Political Science',
        '24' => 'Logic & Scientific Method',
        '25' => 'History',
        '25A' => 'History of Sri Lanka & India',
        '25B' => 'History of Sri Lanka & Europe',
        '25C' => 'History of Sri Lanka & Modern World',
        '26' => 'History of Indian Sub-Continent',
        '27' => 'History of Europe',
        '28' => 'Home Economics',
        '29' => 'Communication & Media Studies',
        '30' => 'History of Modern World',
        // ── Commerce Stream ──
        '31' => 'Business Statistics',
        '32' => 'Business Studies',
        '33' => 'Accounting',
        // ── Religion / Civilization ──
        '41' => 'Buddhism',
        '42' => 'Hinduism',
        '43' => 'Christianity',
        '44' => 'Islam',
        '45' => 'Buddhist Civilization',
        '46' => 'Hindu Civilization',
        '47' => 'Islamic Civilization',
        '48' => 'Greek & Roman Civilization',
        '49' => 'Christian Civilization',
        // ── Aesthetic Subjects ──
        '52' => 'Dancing (Sinhala)',
        '53' => 'Dancing (Bharata)',
        '54' => 'Oriental Music',
        '55' => 'Carnatic Music',
        '56' => 'Western Music',
        '57' => 'Art',
        '58' => 'Drama & Theatre (Tamil)',
        '59' => 'Drama & Theatre (Sinhala)',
        '60' => 'Drama & Theatre (English)',
        // ── Technology (Higher) ──
        '65' => 'Engineering Technology',
        '66' => 'Bio Systems Technology',
        '67' => 'Science for Technology',
        // ── Languages ──
        '71' => 'Sinhala',
        '72' => 'Tamil',
        '73' => 'English',
        '74' => 'Pali',
        '75' => 'Sanskrit',
        '76' => 'Hindi',
        '77' => 'Malay',
        '78' => 'Arabic',
        '79' => 'Korean',
        '80' => 'Chinese',
        '81' => 'French',
        '82' => 'German',
        '83' => 'Russian',
        '84' => 'Japanese',
        '85' => 'English Literature',
        '86' => 'Sinhala Literature',
        '87' => 'Tamil Literature',
    ];

    /**
     * O/L Compulsory subjects (these are the 6 compulsory subjects for every student)
     */
    private const OL_COMPULSORY_POSITIONS = [
        1 => 'Religion',
        2 => 'First Language',
        3 => 'English',
        4 => 'Mathematics',
        5 => 'Science',
        6 => 'History',
    ];

    /**
     * O/L Basket positions (elective subjects)
     */
    private const OL_BASKET_POSITIONS = [
        7 => '1st Basket Subject',
        8 => '2nd Basket Subject',
        9 => '3rd Basket Subject',
    ];

    // ═══════════════════════════════════════════════════════════════
    // Routes
    // ═══════════════════════════════════════════════════════════════

    public function index()
    {
        return Inertia::render('ResultAnalysis/Index', [
            'olSubjectCodes' => self::OL_SUBJECT_CODES,
            'alSubjectCodes' => self::AL_SUBJECT_CODES,
        ]);
    }

    /**
     * Parse uploaded CSV file and store data in session.
     * Enhanced to detect and parse subject codes from official result sheets.
     */
    public function upload(Request $request)
    {
        $request->validate([
            'file' => 'required|file|mimes:csv,txt|max:10240',
            'exam_type' => 'required|in:ol,al',
        ]);

        try {
            $content = file_get_contents($request->file('file')->getRealPath());
            $content = preg_replace('/^\xEF\xBB\xBF/', '', $content);
            $content = str_replace(["\r\n", "\r"], "\n", $content);
            $lines = array_filter(explode("\n", $content), fn($l) => trim($l) !== '');

            if (count($lines) < 2) {
                return response()->json(['error' => 'File must have at least a header row and one data row.'], 422);
            }

            $headers = array_map('trim', str_getcsv($lines[0]));

            $allData = [];
            for ($i = 1; $i < count($lines); $i++) {
                $row = str_getcsv($lines[$i]);
                while (count($row) < count($headers)) $row[] = '';
                $allData[] = array_combine($headers, array_map('trim', $row));
            }

            $examType = $request->exam_type;
            $subjectCodeMap = $examType === 'ol' ? self::OL_SUBJECT_CODES : self::AL_SUBJECT_CODES;

            // Detect if data contains subject codes (format: "CODE GRADE" or "CODEGRADE")
            $detectedFormat = $this->detectDataFormat($allData, $headers, $subjectCodeMap);

            session([
                'result_analysis_data' => $allData,
                'result_analysis_type' => $examType,
                'result_analysis_format' => $detectedFormat,
            ]);

            return response()->json([
                'headers' => $headers,
                'preview' => array_slice($allData, 0, 5),
                'total_rows' => count($allData),
                'detected_format' => $detectedFormat,
                'subject_codes' => $subjectCodeMap,
            ]);
        } catch (\Exception $e) {
            return response()->json(['error' => 'Failed to parse file: ' . $e->getMessage()], 422);
        }
    }

    /**
     * Perform analysis based on column mapping and exam type.
     * Enhanced with subject code parsing, zonal office analytics,
     * and comprehensive grade comparisons.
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
        $detectedFormat = session('result_analysis_format', 'plain');
        if (!$data) {
            return response()->json(['error' => 'No uploaded data. Please upload the file again.'], 422);
        }

        $mapping = $request->column_mapping;
        $examType = $request->exam_type;
        $indexCol = $mapping['index_number'];
        $nameCol = $mapping['name'] ?? null;
        $subjectCols = $mapping['subjects'];
        $subjectCodeMap = $examType === 'ol' ? self::OL_SUBJECT_CODES : self::AL_SUBJECT_CODES;

        // Parse students, resolving subject codes to names
        $students = [];
        $subjectCodeUsage = []; // Track which subject codes appear

        foreach ($data as $row) {
            $indexNumber = trim($row[$indexCol] ?? '');
            if (empty($indexNumber)) continue;

            $student = [
                'index_number' => $indexNumber,
                'name' => $nameCol ? trim($row[$nameCol] ?? '') : '',
                'subjects' => [],
                'subject_codes' => [],
            ];

            foreach ($subjectCols as $subCol) {
                $rawValue = strtoupper(trim($row[$subCol] ?? ''));
                if (empty($rawValue)) continue;

                // Try to parse subject code + grade from the value
                $parsed = $this->parseSubjectCodeGrade($rawValue, $subjectCodeMap);

                if ($parsed) {
                    $subjectName = $parsed['subject_name'];
                    $grade = $parsed['grade'];
                    $code = $parsed['code'];

                    $student['subjects'][$subjectName] = $grade;
                    $student['subject_codes'][$subjectName] = $code;

                    if (!isset($subjectCodeUsage[$code])) {
                        $subjectCodeUsage[$code] = $subjectName;
                    }
                } else {
                    // Plain grade format (no subject code)
                    $grade = $rawValue;
                    if (in_array($grade, ['A', 'B', 'C', 'S', 'W', 'F', 'AB'])) {
                        $student['subjects'][$subCol] = $grade;
                    }
                }
            }

            $students[] = $student;
        }

        // Determine the actual subject list from the parsed data
        $allSubjectNames = [];
        foreach ($students as $student) {
            foreach (array_keys($student['subjects']) as $name) {
                if (!in_array($name, $allSubjectNames)) {
                    $allSubjectNames[] = $name;
                }
            }
        }

        session()->forget(['result_analysis_data', 'result_analysis_type', 'result_analysis_format']);

        if ($examType === 'al') {
            return response()->json($this->analyzeAL($students, $allSubjectNames, $subjectCodeUsage));
        }
        return response()->json($this->analyzeOL($students, $allSubjectNames, $subjectCodeUsage));
    }

    /**
     * Return the subject code maps for frontend use.
     */
    public function subjectCodes(Request $request)
    {
        $type = $request->query('type', 'ol');
        $codes = $type === 'al' ? self::AL_SUBJECT_CODES : self::OL_SUBJECT_CODES;
        return response()->json($codes);
    }

    // ═══════════════════════════════════════════════════════════════
    // Data Format Detection & Parsing
    // ═══════════════════════════════════════════════════════════════

    /**
     * Detect if the CSV data contains subject codes.
     * Returns: 'subject_code' if codes found, 'plain' otherwise.
     */
    private function detectDataFormat(array $data, array $headers, array $subjectCodeMap): string
    {
        $sampleSize = min(5, count($data));
        $codeHits = 0;
        $totalChecks = 0;

        for ($i = 0; $i < $sampleSize; $i++) {
            foreach ($headers as $header) {
                $val = strtoupper(trim($data[$i][$header] ?? ''));
                if (empty($val)) continue;

                // Check if value matches pattern: code + grade (e.g., "32A", "32 A", "32S A", "32SW")
                if (preg_match('/^(\d{2})[A-Z]?\s*[ABCSW]$/i', $val) ||
                    preg_match('/^(\d{2})\s+[ABCSW]$/i', $val) ||
                    preg_match('/^(\d{2})[STEL]\s*[ABCSW]$/i', $val)) {
                    $code = substr($val, 0, 2);
                    if (isset($subjectCodeMap[$code])) {
                        $codeHits++;
                    }
                    $totalChecks++;
                } elseif (in_array($val, ['A', 'B', 'C', 'S', 'W', 'F', 'AB'])) {
                    $totalChecks++;
                }
            }
        }

        return ($totalChecks > 0 && $codeHits / $totalChecks > 0.3) ? 'subject_code' : 'plain';
    }

    /**
     * Parse a cell value that may contain a subject code + grade.
     * Handles various formats from official result sheets:
     *   - "32A"  → code 32, grade A
     *   - "32 A" → code 32, grade A
     *   - "32S A" → code 32 (Sinhala medium), grade A
     *   - "32SW"  → code 32 (Sinhala medium), grade W
     *   - "11SA"  → code 11 (Sinhala medium), grade A
     *   - "80 B"  → code 80, grade B
     */
    private function parseSubjectCodeGrade(string $value, array $subjectCodeMap): ?array
    {
        $value = trim($value);
        if (empty($value)) return null;

        // If it's just a plain grade, return null (handled as plain format)
        if (in_array($value, ['A', 'B', 'C', 'S', 'W', 'F', 'AB'])) {
            return null;
        }

        // Pattern 1: "CODE MEDIUM GRADE" e.g. "32 S A" or "32S A"
        if (preg_match('/^(\d{2})\s*([STEL])?\s+([ABCSWF])$/i', $value, $m)) {
            $code = $m[1];
            $grade = strtoupper($m[3]);
            if (isset($subjectCodeMap[$code]) && in_array($grade, ['A', 'B', 'C', 'S', 'W', 'F'])) {
                return ['code' => $code, 'subject_name' => $subjectCodeMap[$code], 'grade' => $grade];
            }
        }

        // Pattern 2: "CODEMEDIUMGRADE" e.g. "32SA", "11SB", "80B"
        if (preg_match('/^(\d{2})([STEL])?([ABCSWF])$/i', $value, $m)) {
            $code = $m[1];
            $grade = strtoupper($m[3]);
            if (isset($subjectCodeMap[$code]) && in_array($grade, ['A', 'B', 'C', 'S', 'W', 'F'])) {
                return ['code' => $code, 'subject_name' => $subjectCodeMap[$code], 'grade' => $grade];
            }
        }

        // Pattern 3: "CODE GRADE" e.g. "32 A", "80 B"
        if (preg_match('/^(\d{2})\s+([ABCSWF])$/i', $value, $m)) {
            $code = $m[1];
            $grade = strtoupper($m[2]);
            if (isset($subjectCodeMap[$code]) && in_array($grade, ['A', 'B', 'C', 'S', 'W', 'F'])) {
                return ['code' => $code, 'subject_name' => $subjectCodeMap[$code], 'grade' => $grade];
            }
        }

        // Pattern 4: Sub-variants like "25A", "25B", "25C" for History variants
        if (preg_match('/^(\d{2}[ABC])\s*([STEL])?\s*([ABCSWF])$/i', $value, $m)) {
            $code = strtoupper($m[1]);
            $grade = strtoupper($m[3]);
            if (isset($subjectCodeMap[$code]) && in_array($grade, ['A', 'B', 'C', 'S', 'W', 'F'])) {
                return ['code' => $code, 'subject_name' => $subjectCodeMap[$code], 'grade' => $grade];
            }
        }

        return null;
    }

    // ═══════════════════════════════════════════════════════════════
    // O/L Analysis (Enhanced for Zonal Education Office Reports)
    // ═══════════════════════════════════════════════════════════════

    private function analyzeOL(array $students, array $subjectNames, array $subjectCodeUsage): array
    {
        $results = [];
        foreach ($students as $student) {
            $s6Count = 0;
            $c3Count = 0;
            $aCount = 0;
            $totalSubjects = count($student['subjects']);

            foreach ($student['subjects'] as $grade) {
                if (in_array($grade, ['A', 'B', 'C', 'S'])) $s6Count++;
                if (in_array($grade, ['A', 'B', 'C'])) $c3Count++;
                if ($grade === 'A') $aCount++;
            }

            $results[] = [
                'index_number'   => $student['index_number'],
                'name'           => $student['name'],
                'subjects'       => $student['subjects'],
                'subject_codes'  => $student['subject_codes'],
                's6'             => $s6Count,
                'c3'             => $c3Count,
                'a_count'        => $aCount,
                'qualifies_s6'   => $s6Count >= 6,
                'qualifies_c3'   => $c3Count >= 3,
                'total_subjects' => $totalSubjects,
                'all_pass'       => $s6Count === $totalSubjects && $totalSubjects > 0,
                'all_abc'        => $c3Count === $totalSubjects && $totalSubjects > 0,
            ];
        }

        // Sort: first by A count desc, then s6 desc, then c3 desc
        usort($results, function ($a, $b) {
            if ($a['a_count'] !== $b['a_count']) return $b['a_count'] - $a['a_count'];
            if ($a['s6'] !== $b['s6']) return $b['s6'] - $a['s6'];
            return $b['c3'] - $a['c3'];
        });

        foreach ($results as $i => &$r) {
            $r['rank'] = $i + 1;
        }
        unset($r);

        $totalStudents = count($results);
        $s6Qualifiers = count(array_filter($results, fn($r) => $r['qualifies_s6']));
        $c3Qualifiers = count(array_filter($results, fn($r) => $r['qualifies_c3']));
        $allPassCount = count(array_filter($results, fn($r) => $r['all_pass']));
        $allAbcCount = count(array_filter($results, fn($r) => $r['all_abc']));

        // 9A count, 8A, 7A etc.
        $aDistribution = [];
        for ($i = 9; $i >= 0; $i--) {
            $count = count(array_filter($results, fn($r) => $r['a_count'] >= $i));
            $aDistribution[$i . 'A+'] = $count;
        }

        // Distinct A-count distribution (exactly N A's)
        $exactADistribution = [];
        for ($i = 9; $i >= 0; $i--) {
            $exactADistribution[$i . 'A'] = count(array_filter($results, fn($r) => $r['a_count'] === $i));
        }

        // S6 distribution
        $s6Distribution = [];
        for ($i = 9; $i >= 0; $i--) {
            $s6Distribution[$i] = count(array_filter($results, fn($r) => $r['s6'] === $i));
        }

        // Subject-wise analysis
        $subjectAnalysis = $this->buildSubjectAnalysis($students, $subjectNames);

        // Zonal office style summary
        $zonalSummary = $this->buildOLZonalSummary($results, $totalStudents, $subjectAnalysis);

        return [
            'type' => 'ol',
            'students' => $results,
            'subject_analysis' => $subjectAnalysis,
            'subject_code_usage' => $subjectCodeUsage,
            'summary' => [
                'total_students'    => $totalStudents,
                's6_qualifiers'     => $s6Qualifiers,
                'c3_qualifiers'     => $c3Qualifiers,
                's6_percentage'     => $totalStudents > 0 ? round(($s6Qualifiers / $totalStudents) * 100, 1) : 0,
                'c3_percentage'     => $totalStudents > 0 ? round(($c3Qualifiers / $totalStudents) * 100, 1) : 0,
                'all_pass_count'    => $allPassCount,
                'all_pass_pct'      => $totalStudents > 0 ? round(($allPassCount / $totalStudents) * 100, 1) : 0,
                'all_abc_count'     => $allAbcCount,
                'all_abc_pct'       => $totalStudents > 0 ? round(($allAbcCount / $totalStudents) * 100, 1) : 0,
                'a_distribution'    => $aDistribution,
                'exact_a_distribution' => $exactADistribution,
                's6_distribution'   => $s6Distribution,
            ],
            'zonal_summary' => $zonalSummary,
        ];
    }

    /**
     * Build Zonal Education Office style summary for O/L results.
     * This is the format commonly requested by kalapaya/education offices.
     */
    private function buildOLZonalSummary(array $results, int $totalStudents, array $subjectAnalysis): array
    {
        $summary = [];

        // Overall performance tiers
        $summary['performance_tiers'] = [
            ['label' => '9A', 'count' => count(array_filter($results, fn($r) => $r['a_count'] === 9)), 'pct' => 0],
            ['label' => '8A', 'count' => count(array_filter($results, fn($r) => $r['a_count'] === 8)), 'pct' => 0],
            ['label' => '7A', 'count' => count(array_filter($results, fn($r) => $r['a_count'] === 7)), 'pct' => 0],
            ['label' => '6A', 'count' => count(array_filter($results, fn($r) => $r['a_count'] === 6)), 'pct' => 0],
            ['label' => '5A', 'count' => count(array_filter($results, fn($r) => $r['a_count'] === 5)), 'pct' => 0],
            ['label' => '4A', 'count' => count(array_filter($results, fn($r) => $r['a_count'] === 4)), 'pct' => 0],
            ['label' => '3A', 'count' => count(array_filter($results, fn($r) => $r['a_count'] === 3)), 'pct' => 0],
            ['label' => '2A', 'count' => count(array_filter($results, fn($r) => $r['a_count'] === 2)), 'pct' => 0],
            ['label' => '1A', 'count' => count(array_filter($results, fn($r) => $r['a_count'] === 1)), 'pct' => 0],
            ['label' => '0A', 'count' => count(array_filter($results, fn($r) => $r['a_count'] === 0)), 'pct' => 0],
        ];

        foreach ($summary['performance_tiers'] as &$tier) {
            $tier['pct'] = $totalStudents > 0 ? round(($tier['count'] / $totalStudents) * 100, 1) : 0;
        }
        unset($tier);

        // Qualification summary
        $summary['qualification'] = [
            [
                'label' => 'සමත් 6 හෝ ඊට වැඩි (S6+)',
                'label_en' => 'Pass 6 or more subjects (S6+)',
                'count' => count(array_filter($results, fn($r) => $r['qualifies_s6'])),
                'pct' => $totalStudents > 0 ? round((count(array_filter($results, fn($r) => $r['qualifies_s6'])) / $totalStudents) * 100, 1) : 0,
            ],
            [
                'label' => 'සාමාර්ථ 3 හෝ ඊට වැඩි (C3+)',
                'label_en' => 'Credit 3 or more subjects (C3+)',
                'count' => count(array_filter($results, fn($r) => $r['qualifies_c3'])),
                'pct' => $totalStudents > 0 ? round((count(array_filter($results, fn($r) => $r['qualifies_c3'])) / $totalStudents) * 100, 1) : 0,
            ],
            [
                'label' => 'සියලුම විෂයයන් සමත් (All Pass)',
                'label_en' => 'Pass all subjects',
                'count' => count(array_filter($results, fn($r) => $r['all_pass'])),
                'pct' => $totalStudents > 0 ? round((count(array_filter($results, fn($r) => $r['all_pass'])) / $totalStudents) * 100, 1) : 0,
            ],
            [
                'label' => 'සියලු විෂයයන් A/B/C (All ABC)',
                'label_en' => 'All subjects A, B or C',
                'count' => count(array_filter($results, fn($r) => $r['all_abc'])),
                'pct' => $totalStudents > 0 ? round((count(array_filter($results, fn($r) => $r['all_abc'])) / $totalStudents) * 100, 1) : 0,
            ],
        ];

        // Subject-wise pass/fail summary for zonal report
        $summary['subject_performance'] = [];
        foreach ($subjectAnalysis as $sa) {
            $summary['subject_performance'][] = [
                'subject'    => $sa['subject'],
                'code'       => $sa['code'] ?? '',
                'total'      => $sa['total'],
                'a_count'    => $sa['a_count'],
                'b_count'    => $sa['b_count'],
                'c_count'    => $sa['c_count'],
                's_count'    => $sa['s_count'],
                'w_count'    => $sa['w_count'],
                'pass_count' => $sa['pass_count'],
                'fail_count' => $sa['total'] - $sa['pass_count'],
                'pass_rate'  => $sa['pass_rate'],
                'fail_rate'  => $sa['total'] > 0 ? round((($sa['total'] - $sa['pass_count']) / $sa['total']) * 100, 1) : 0,
                'a_pct'      => $sa['total'] > 0 ? round(($sa['a_count'] / $sa['total']) * 100, 1) : 0,
                'b_pct'      => $sa['total'] > 0 ? round(($sa['b_count'] / $sa['total']) * 100, 1) : 0,
                'c_pct'      => $sa['total'] > 0 ? round(($sa['c_count'] / $sa['total']) * 100, 1) : 0,
                's_pct'      => $sa['total'] > 0 ? round(($sa['s_count'] / $sa['total']) * 100, 1) : 0,
                'w_pct'      => $sa['total'] > 0 ? round(($sa['w_count'] / $sa['total']) * 100, 1) : 0,
            ];
        }

        return $summary;
    }

    // ═══════════════════════════════════════════════════════════════
    // A/L Analysis (Enhanced)
    // ═══════════════════════════════════════════════════════════════

    private function analyzeAL(array $students, array $subjectNames, array $subjectCodeUsage): array
    {
        // Build marks and stats
        $subjectMarksMap = [];
        foreach ($subjectNames as $subject) {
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

        $subjectStats = [];
        foreach ($subjectNames as $subject) {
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

        // Calculate Z-scores
        $results = [];
        foreach ($students as $student) {
            $zScores = [];
            $totalZ = 0;
            $zCount = 0;
            $aCount = 0;
            $passCount = 0;

            foreach ($subjectNames as $subject) {
                $grade = $student['subjects'][$subject] ?? null;
                if ($grade && $grade !== 'AB') {
                    if ($grade === 'A') $aCount++;
                    if (in_array($grade, ['A', 'B', 'C', 'S'])) $passCount++;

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

            $mainSubjects = count(array_filter($student['subjects'], fn($g) => $g !== 'AB'));

            $results[] = [
                'index_number'   => $student['index_number'],
                'name'           => $student['name'],
                'subjects'       => $student['subjects'],
                'subject_codes'  => $student['subject_codes'],
                'z_scores'       => $zScores,
                'avg_z_score'    => $zCount > 0 ? round($totalZ / $zCount, 2) : 0,
                'total_subjects' => $mainSubjects,
                'a_count'        => $aCount,
                'pass_count'     => $passCount,
                'eligible'       => $passCount >= 3,
            ];
        }

        usort($results, fn($a, $b) => $b['avg_z_score'] <=> $a['avg_z_score']);
        foreach ($results as $i => &$r) {
            $r['rank'] = $i + 1;
        }
        unset($r);

        $totalStudents = count($results);
        $eligibleCount = count(array_filter($results, fn($r) => $r['eligible']));

        $aDistribution = [];
        for ($i = 3; $i >= 0; $i--) {
            $aDistribution[$i . 'A'] = count(array_filter($results, fn($r) => $r['a_count'] === $i));
        }

        $subjectAnalysis = $this->buildSubjectAnalysis($students, $subjectNames);

        // A/L zonal summary
        $zonalSummary = [
            'performance_tiers' => [
                ['label' => '3A', 'count' => $aDistribution['3A'], 'pct' => $totalStudents > 0 ? round(($aDistribution['3A'] / $totalStudents) * 100, 1) : 0],
                ['label' => '2A', 'count' => $aDistribution['2A'], 'pct' => $totalStudents > 0 ? round(($aDistribution['2A'] / $totalStudents) * 100, 1) : 0],
                ['label' => '1A', 'count' => $aDistribution['1A'], 'pct' => $totalStudents > 0 ? round(($aDistribution['1A'] / $totalStudents) * 100, 1) : 0],
                ['label' => '0A', 'count' => $aDistribution['0A'], 'pct' => $totalStudents > 0 ? round(($aDistribution['0A'] / $totalStudents) * 100, 1) : 0],
            ],
            'qualification' => [
                [
                    'label' => 'විශ්වවිද්‍යාල සුදුසුකම්ලත් (Eligible)',
                    'label_en' => 'University eligible (3 passes)',
                    'count' => $eligibleCount,
                    'pct' => $totalStudents > 0 ? round(($eligibleCount / $totalStudents) * 100, 1) : 0,
                ],
            ],
            'subject_performance' => [],
        ];

        foreach ($subjectAnalysis as $sa) {
            $zonalSummary['subject_performance'][] = [
                'subject'    => $sa['subject'],
                'code'       => $sa['code'] ?? '',
                'total'      => $sa['total'],
                'a_count'    => $sa['a_count'],
                'b_count'    => $sa['b_count'],
                'c_count'    => $sa['c_count'],
                's_count'    => $sa['s_count'],
                'w_count'    => $sa['w_count'],
                'pass_count' => $sa['pass_count'],
                'fail_count' => $sa['total'] - $sa['pass_count'],
                'pass_rate'  => $sa['pass_rate'],
                'fail_rate'  => $sa['total'] > 0 ? round((($sa['total'] - $sa['pass_count']) / $sa['total']) * 100, 1) : 0,
                'a_pct'      => $sa['total'] > 0 ? round(($sa['a_count'] / $sa['total']) * 100, 1) : 0,
                'b_pct'      => $sa['total'] > 0 ? round(($sa['b_count'] / $sa['total']) * 100, 1) : 0,
                'c_pct'      => $sa['total'] > 0 ? round(($sa['c_count'] / $sa['total']) * 100, 1) : 0,
                's_pct'      => $sa['total'] > 0 ? round(($sa['s_count'] / $sa['total']) * 100, 1) : 0,
                'w_pct'      => $sa['total'] > 0 ? round(($sa['w_count'] / $sa['total']) * 100, 1) : 0,
            ];
        }

        return [
            'type'             => 'al',
            'students'         => $results,
            'subject_analysis' => $subjectAnalysis,
            'subject_stats'    => $subjectStats,
            'subject_code_usage' => $subjectCodeUsage,
            'summary'          => [
                'total_students'    => $totalStudents,
                'top_z_score'       => !empty($results) ? $results[0]['avg_z_score'] : 0,
                'eligible_count'    => $eligibleCount,
                'eligible_pct'      => $totalStudents > 0 ? round(($eligibleCount / $totalStudents) * 100, 1) : 0,
                'a_distribution'    => $aDistribution,
            ],
            'zonal_summary' => $zonalSummary,
        ];
    }

    // ═══════════════════════════════════════════════════════════════
    // Shared Helpers
    // ═══════════════════════════════════════════════════════════════

    private function buildSubjectAnalysis(array $students, array $subjectNames): array
    {
        $subjectCodeMap = array_merge(
            array_flip(self::OL_SUBJECT_CODES),
            array_flip(self::AL_SUBJECT_CODES)
        );

        $analysis = [];
        foreach ($subjectNames as $subject) {
            $grades = [];
            foreach ($students as $student) {
                if (isset($student['subjects'][$subject])) {
                    $grades[] = $student['subjects'][$subject];
                }
            }

            $total = count($grades);
            $passCount = count(array_filter($grades, fn($g) => in_array($g, ['A', 'B', 'C', 'S'])));
            $gradeDist = array_count_values($grades);
            $aCount = $gradeDist['A'] ?? 0;
            $bCount = $gradeDist['B'] ?? 0;
            $cCount = $gradeDist['C'] ?? 0;
            $sCount = $gradeDist['S'] ?? 0;
            $wCount = ($gradeDist['W'] ?? 0) + ($gradeDist['F'] ?? 0);

            $analysis[] = [
                'subject'            => $subject,
                'code'               => $subjectCodeMap[$subject] ?? '',
                'total'              => $total,
                'pass_count'         => $passCount,
                'fail_count'         => $total - $passCount,
                'pass_rate'          => $total > 0 ? round(($passCount / $total) * 100, 1) : 0,
                'fail_rate'          => $total > 0 ? round((($total - $passCount) / $total) * 100, 1) : 0,
                'grade_distribution' => $gradeDist,
                'a_count'            => $aCount,
                'b_count'            => $bCount,
                'c_count'            => $cCount,
                's_count'            => $sCount,
                'w_count'            => $wCount,
                'a_pct'              => $total > 0 ? round(($aCount / $total) * 100, 1) : 0,
                'b_pct'              => $total > 0 ? round(($bCount / $total) * 100, 1) : 0,
                'c_pct'              => $total > 0 ? round(($cCount / $total) * 100, 1) : 0,
                's_pct'              => $total > 0 ? round(($sCount / $total) * 100, 1) : 0,
                'w_pct'              => $total > 0 ? round(($wCount / $total) * 100, 1) : 0,
            ];
        }

        usort($analysis, fn($a, $b) => $b['pass_rate'] <=> $a['pass_rate']);

        return $analysis;
    }

    private function gradeToMarks(string $grade): ?int
    {
        return match($grade) {
            'A'     => 85,
            'B'     => 70,
            'C'     => 60,
            'S'     => 45,
            'W','F' => 25,
            default => null,
        };
    }
}
