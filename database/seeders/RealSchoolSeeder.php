<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\Grade;
use App\Models\SchoolClass;
use App\Models\Allocation;
use App\Models\ClassSubjectTeacher;
use App\Models\Student;
use App\Models\AcademicYear;
use App\Models\WeekDay;
use App\Models\TimeSlot;
use App\Models\SystemSetting;
use App\Services\TimeSlotGenerator;
use Carbon\Carbon;

class RealSchoolSeeder extends Seeder
{
    public function run(): void
    {
        try {
            // Clean slate
            DB::table('timetable_entries')->delete();
            DB::table('class_subject_teachers')->delete();
            DB::table('allocations')->delete();
            DB::table('classes')->delete();
            DB::table('grade_subject')->delete();
            DB::table('teacher_subject')->delete();
            DB::table('grades')->delete();
            DB::table('teachers')->delete();
            DB::table('subjects')->delete();
            DB::table('students')->delete();

            // 1. Academic Year
            $academicYear = AcademicYear::firstOrCreate(
                ['name' => '2026'],
                ['start_date' => '2026-01-05', 'end_date' => '2026-12-15', 'is_current' => true, 'current_term' => 1]
            );

            // 2. Week Days
            $dayNames = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday'];
            foreach ($dayNames as $i => $day) {
                WeekDay::firstOrCreate(
                    ['day_number' => $i + 1],
                    ['name' => $day, 'is_working_day' => true]
                );
            }

            // 3. Time Slots
            $this->createTimeSlots();

            // 4. Grades (1-13)
            $grades = [];
            for ($i = 1; $i <= 13; $i++) {
                $grades[$i] = Grade::firstOrCreate(
                    ['level' => $i],
                    ['name' => "Grade $i"]
                );
            }

            // 5. Subjects
            $subjects = $this->createSubjects();

            // 6. Teachers
            $teachers = $this->createTeachers($subjects);

            // 7. Classes & Curriculum (Grades 1-11)
            for ($g = 1; $g <= 11; $g++) {
                $grade = $grades[$g];
                $classes = [];
                // Primary (1-5) usually has fewer parallel classes, but for consistency let's use A/B
                // Secondary (6-11) has A/B/C
                $sections = ($g <= 5) ? ['A', 'B'] : ['A', 'B', 'C'];
                
                foreach ($sections as $section) {
                    $classes[$section] = SchoolClass::firstOrCreate(
                        ['grade_id' => $grade->id, 'name' => "{$g}-{$section}"]
                    );
                }

                if ($g <= 5) {
                    $this->assignPrimaryCurriculum($grade, $classes, $subjects, $teachers);
                } else {
                    $this->assignOlCurriculum($grade, $classes, $subjects, $teachers);
                }
            }

            // 8. A/L Classes & Curriculum (Grades 12-13)
            foreach ([12, 13] as $g) {
                $grade = $grades[$g];
                $sciClass = SchoolClass::firstOrCreate(['grade_id' => $grade->id, 'name' => "{$g}-Science"]);
                $artsClass = SchoolClass::firstOrCreate(['grade_id' => $grade->id, 'name' => "{$g}-Arts"]);
                $commClass = SchoolClass::firstOrCreate(['grade_id' => $grade->id, 'name' => "{$g}-Commerce"]);
                $techClass = SchoolClass::firstOrCreate(['grade_id' => $grade->id, 'name' => "{$g}-Technology"]);
                $this->assignAlCurriculum($grade, $sciClass, $artsClass, $commClass, $techClass, $subjects, $teachers);
            }

            // 9. Students (~1000)
            $this->createStudents($grades);

            echo "=== Seeding Complete ===" . PHP_EOL;
            echo "Subjects: " . Subject::count() . PHP_EOL;
            echo "Teachers: " . Teacher::count() . PHP_EOL;
            echo "Students: " . Student::count() . PHP_EOL;
            echo "Classes: " . SchoolClass::count() . PHP_EOL;
            echo "Grade-Subject links: " . DB::table('grade_subject')->count() . PHP_EOL;
            echo "Allocations (CST): " . ClassSubjectTeacher::count() . PHP_EOL;

        } catch (\Exception $e) {
            echo "ERROR: " . $e->getMessage() . PHP_EOL;
            echo "File: " . $e->getFile() . ":" . $e->getLine() . PHP_EOL;
            echo $e->getTraceAsString() . PHP_EOL;
        }
    }

    private function createTimeSlots(): void
    {
        // Save default settings (matching Sri Lanka school standard)
        // These become the defaults for the Settings page
        SystemSetting::updateOrCreate(
            ['key' => 'school_timing_config'],
            ['value' => [
                'same_time_all_week' => true,
                'global' => ['start' => '07:30', 'end' => '13:30'],
                'days' => [
                    'Monday'    => ['start' => '07:30', 'end' => '13:30', 'active' => true],
                    'Tuesday'   => ['start' => '07:30', 'end' => '13:30', 'active' => true],
                    'Wednesday' => ['start' => '07:30', 'end' => '13:30', 'active' => true],
                    'Thursday'  => ['start' => '07:30', 'end' => '13:30', 'active' => true],
                    'Friday'    => ['start' => '07:30', 'end' => '13:30', 'active' => true],
                ],
            ]]
        );

        SystemSetting::updateOrCreate(
            ['key' => 'period_structure_config'],
            ['value' => [
                'duration_minutes' => 40,
                'assembly_minutes' => 15,
                'breaks' => [
                    ['name' => 'e.g. Interval', 'start' => '08:25', 'end' => '08:30'],
                    ['name' => 'Interval', 'start' => '10:30', 'end' => '10:50'],
                ],
                'special_assembly' => [
                    'active' => false,
                    'day' => 'Monday',
                    'duration' => 30,
                    'strategy' => 'reduce_duration',
                ],
            ]]
        );

        // Generate time slots from settings (same as Settings page save does)
        try {
            TimeSlotGenerator::generate();
            echo "Time slots generated from settings." . PHP_EOL;
        } catch (\Exception $e) {
            echo "TimeSlot generation failed, using fallback: " . $e->getMessage() . PHP_EOL;
            // Fallback: create slots manually if generator fails
            $this->createTimeSlotsManual();
        }
    }

    private function createTimeSlotsManual(): void
    {
        $slots = [
            ['slot_number' => 0, 'start_time' => '07:30', 'end_time' => '07:45', 'is_assembly' => true, 'is_break' => false, 'label' => 'Morning Assembly'],
            ['slot_number' => 1, 'start_time' => '07:45', 'end_time' => '08:25', 'is_assembly' => false, 'is_break' => false, 'label' => 'Period 1'],
            ['slot_number' => 2, 'start_time' => '08:25', 'end_time' => '09:05', 'is_assembly' => false, 'is_break' => false, 'label' => 'Period 2'],
            ['slot_number' => 3, 'start_time' => '09:05', 'end_time' => '09:45', 'is_assembly' => false, 'is_break' => false, 'label' => 'Period 3'],
            ['slot_number' => 91, 'start_time' => '09:45', 'end_time' => '10:05', 'is_assembly' => false, 'is_break' => true, 'label' => 'Interval'],
            ['slot_number' => 4, 'start_time' => '10:05', 'end_time' => '10:45', 'is_assembly' => false, 'is_break' => false, 'label' => 'Period 4'],
            ['slot_number' => 5, 'start_time' => '10:45', 'end_time' => '11:25', 'is_assembly' => false, 'is_break' => false, 'label' => 'Period 5'],
            ['slot_number' => 6, 'start_time' => '11:25', 'end_time' => '12:05', 'is_assembly' => false, 'is_break' => false, 'label' => 'Period 6'],
            ['slot_number' => 92, 'start_time' => '12:05', 'end_time' => '12:25', 'is_assembly' => false, 'is_break' => true, 'label' => 'Lunch'],
            ['slot_number' => 7, 'start_time' => '12:25', 'end_time' => '13:05', 'is_assembly' => false, 'is_break' => false, 'label' => 'Period 7'],
            ['slot_number' => 8, 'start_time' => '13:05', 'end_time' => '13:30', 'is_assembly' => false, 'is_break' => false, 'label' => 'Period 8'],
        ];
        DB::table('time_slots')->truncate();
        foreach ($slots as $slot) {
            TimeSlot::create($slot);
        }
    }

    private function createSubjects(): array
    {
        $list = [
            // ===== PRIMARY (Grades 1-5) =====
            'Mathematics (Primary)' => ['code' => 'MATH-P', 'color' => '#fcd34d', 'cat' => 'primary', 'label' => 'Primary', 'periods' => 5],
            'Sinhala Language (Primary)' => ['code' => 'SIN-P', 'color' => '#fca5a5', 'cat' => 'primary', 'label' => 'Primary', 'periods' => 5],
            'Tamil Language (Primary)' => ['code' => 'TAM-P', 'color' => '#a78bfa', 'cat' => 'primary', 'label' => 'Primary', 'periods' => 5],
            'English Language (Primary)' => ['code' => 'ENG-P', 'color' => '#cbd5e1', 'cat' => 'primary', 'label' => 'Primary', 'periods' => 5],
            'Environmental Studies' => ['code' => 'ENV', 'color' => '#86efac', 'cat' => 'primary', 'label' => 'Primary', 'periods' => 5],
            'Religion (Primary)' => ['code' => 'REL-P', 'color' => '#fbbf24', 'cat' => 'primary', 'label' => 'Primary', 'periods' => 2],
            'Play Activities' => ['code' => 'PLAY', 'color' => '#f9a8d4', 'cat' => 'primary', 'label' => 'Primary', 'periods' => 3],
            'Creative Activities' => ['code' => 'CREATE', 'color' => '#f472b6', 'cat' => 'primary', 'label' => 'Primary', 'periods' => 3],
            'Life Skills' => ['code' => 'LIFE', 'color' => '#fca5a5', 'cat' => 'primary', 'label' => 'Primary', 'periods' => 3],
            'Computer Awareness' => ['code' => 'COMP', 'color' => '#67e8f9', 'cat' => 'primary', 'label' => 'Primary', 'periods' => 2],
            'Library' => ['code' => 'LIB', 'color' => '#a7f3d0', 'cat' => 'primary', 'label' => 'Primary', 'periods' => 1],

            // ===== CORE SUBJECTS (Grades 6-11 O/L) =====
            'Buddhism'              => ['code' => 'BUD',   'color' => '#fcd34d', 'cat' => 'core',     'label' => 'Core Subjects',            'periods' => 2],
            'Catholicism'           => ['code' => 'RC',    'color' => '#fbbf24', 'cat' => 'core',     'label' => 'Core Subjects',            'periods' => 2],
            'Christianity'          => ['code' => 'CHR',   'color' => '#f59e0b', 'cat' => 'core',     'label' => 'Core Subjects',            'periods' => 2],
            'Islam'                 => ['code' => 'ISL',   'color' => '#10b981', 'cat' => 'core',     'label' => 'Core Subjects',            'periods' => 2],
            'Hinduism'              => ['code' => 'HIN',   'color' => '#d97706', 'cat' => 'core',     'label' => 'Core Subjects',            'periods' => 2],
            'Sinhala Language'      => ['code' => 'SIN',   'color' => '#fca5a5', 'cat' => 'core',     'label' => 'Core Subjects',            'periods' => 5],
            'Tamil Language'        => ['code' => 'TAM',   'color' => '#a78bfa', 'cat' => 'core',     'label' => 'Core Subjects',            'periods' => 5],
            'Mathematics'           => ['code' => 'MATH',  'color' => '#93c5fd', 'cat' => 'core',     'label' => 'Core Subjects',            'periods' => 6],
            'Science'               => ['code' => 'SCI',   'color' => '#86efac', 'cat' => 'core',     'label' => 'Core Subjects',            'periods' => 5],
            'English Language'      => ['code' => 'ENG',   'color' => '#cbd5e1', 'cat' => 'core',     'label' => 'Core Subjects',            'periods' => 4],
            'History'               => ['code' => 'HIS',   'color' => '#fdba74', 'cat' => 'core',     'label' => 'Core Subjects',            'periods' => 2],
            'Library (Secondary)'   => ['code' => 'LIB-S', 'color' => '#a7f3d0', 'cat' => 'core',    'label' => 'Core Subjects',            'periods' => 1],

            // ===== O/L BASKET SUBJECTS =====
            // BASKET I (කූඩය I) - Social Sciences / Humanities
            'Geography'             => ['code' => 'GEO',   'color' => '#d8b4fe', 'cat' => 'basket',   'label' => 'කූඩය I / Basket I',       'periods' => 3, 'basket' => 1],
            'Civic Education'       => ['code' => 'CIV',   'color' => '#c4b5fd', 'cat' => 'basket',   'label' => 'කූඩය I / Basket I',       'periods' => 3, 'basket' => 1],
            'Entrepreneurship Studies' => ['code' => 'ENT', 'color' => '#8b5cf6', 'cat' => 'basket',   'label' => 'කූඩය I / Basket I',       'periods' => 3, 'basket' => 1],
            'Business & Accounting Studies' => ['code' => 'BAS', 'color' => '#7c3aed', 'cat' => 'basket', 'label' => 'කූඩය I / Basket I',   'periods' => 3, 'basket' => 1],
            'Sinhala Literature'    => ['code' => 'SINLIT','color' => '#fca5a5', 'cat' => 'basket',   'label' => 'කූඩය I / Basket I',       'periods' => 3, 'basket' => 1],
            'Tamil Literature'      => ['code' => 'TAMLIT','color' => '#a78bfa', 'cat' => 'basket',   'label' => 'කූඩය I / Basket I',       'periods' => 3, 'basket' => 1],

            // BASKET II (කූඩය II) - Aesthetic / Creative
            'Eastern Music'         => ['code' => 'MUS-E', 'color' => '#f9a8d4', 'cat' => 'basket',   'label' => 'කූඩය II / Basket II',     'periods' => 3, 'basket' => 2],
            'Western Music'         => ['code' => 'MUS-W', 'color' => '#f472b6', 'cat' => 'basket',   'label' => 'කූඩය II / Basket II',     'periods' => 3, 'basket' => 2],
            'Art'                   => ['code' => 'ART',   'color' => '#fb7185', 'cat' => 'basket',   'label' => 'කූඩය II / Basket II',     'periods' => 3, 'basket' => 2],
            'Dancing'               => ['code' => 'DAN',   'color' => '#e879f9', 'cat' => 'basket',   'label' => 'කූඩය II / Basket II',     'periods' => 3, 'basket' => 2],
            'Drama & Theatre'       => ['code' => 'DRA',   'color' => '#d946ef', 'cat' => 'basket',   'label' => 'කූඩය II / Basket II',     'periods' => 3, 'basket' => 2],

            // BASKET III (කූඩය III) - Technical / Practical
            'ICT'                   => ['code' => 'ICT',   'color' => '#67e8f9', 'cat' => 'basket',   'label' => 'කූඩය III / Basket III',   'periods' => 3, 'basket' => 3],
            'Health & Physical Education' => ['code' => 'HPE', 'color' => '#4ade80', 'cat' => 'basket', 'label' => 'කූඩය III / Basket III', 'periods' => 3, 'basket' => 3],
            'Agriculture & Food Tech' => ['code' => 'AGRI', 'color' => '#a3e635', 'cat' => 'basket',  'label' => 'කූඩය III / Basket III',   'periods' => 3, 'basket' => 3],
            'Home Economics'        => ['code' => 'HOME',  'color' => '#84cc16', 'cat' => 'basket',   'label' => 'කූඩය III / Basket III',   'periods' => 3, 'basket' => 3],
            'Communication & Media Studies' => ['code' => 'MEDIA', 'color' => '#22d3ee', 'cat' => 'basket', 'label' => 'කූඩය III / Basket III', 'periods' => 3, 'basket' => 3],
            'Design & Technology'   => ['code' => 'D&T',   'color' => '#94a3b8', 'cat' => 'basket',   'label' => 'කූඩය III / Basket III',   'periods' => 3, 'basket' => 3],
            'Foreign Language (Japanese)' => ['code' => 'JAP', 'color' => '#fda4af', 'cat' => 'basket', 'label' => 'කූඩය III / Basket III', 'periods' => 3, 'basket' => 3],
            'Foreign Language (French)'   => ['code' => 'FRE', 'color' => '#fda4af', 'cat' => 'basket', 'label' => 'කූඩය III / Basket III', 'periods' => 3, 'basket' => 3],
            'Foreign Language (Hindi)'    => ['code' => 'HIN-L', 'color' => '#fda4af', 'cat' => 'basket', 'label' => 'කූඩය III / Basket III', 'periods' => 3, 'basket' => 3],
            'Foreign Language (Arabic)'   => ['code' => 'ARA', 'color' => '#fda4af', 'cat' => 'basket', 'label' => 'කූඩය III / Basket III', 'periods' => 3, 'basket' => 3],
            'Foreign Language (Chinese)'  => ['code' => 'CHI', 'color' => '#fda4af', 'cat' => 'basket', 'label' => 'කූඩය III / Basket III', 'periods' => 3, 'basket' => 3],
            'Foreign Language (Korean)'   => ['code' => 'KOR', 'color' => '#fda4af', 'cat' => 'basket', 'label' => 'කූඩය III / Basket III', 'periods' => 3, 'basket' => 3],
            'Foreign Language (German)'   => ['code' => 'GER', 'color' => '#fda4af', 'cat' => 'basket', 'label' => 'කූඩය III / Basket III', 'periods' => 3, 'basket' => 3],

            // ===== A/L SCIENCE STREAM =====
            'Biology'               => ['code' => 'BIO',   'color' => '#86efac', 'cat' => 'al_science',  'label' => 'A/L Science',           'periods' => 8],
            'Physics'               => ['code' => 'PHY',   'color' => '#60a5fa', 'cat' => 'al_science',  'label' => 'A/L Science',           'periods' => 8],
            'Chemistry'             => ['code' => 'CHEM',  'color' => '#34d399', 'cat' => 'al_science',  'label' => 'A/L Science',           'periods' => 8],
            'Combined Mathematics'  => ['code' => 'CMATH', 'color' => '#818cf8', 'cat' => 'al_science',  'label' => 'A/L Science',           'periods' => 8],
            'Agricultural Science'  => ['code' => 'AGRISCI', 'color' => '#bef264', 'cat' => 'al_science', 'label' => 'A/L Science',          'periods' => 8],

            // ===== A/L ARTS STREAM =====
            'Political Science'     => ['code' => 'POLS',  'color' => '#c084fc', 'cat' => 'al_arts',     'label' => 'A/L Arts',               'periods' => 8],
            'Logic & Scientific Method' => ['code' => 'LOGIC', 'color' => '#e879f9', 'cat' => 'al_arts', 'label' => 'A/L Arts',               'periods' => 8],
            'Buddhist Civilization' => ['code' => 'BUDCIV', 'color' => '#fcd34d', 'cat' => 'al_arts',    'label' => 'A/L Arts',               'periods' => 8],
            'Hindu Civilization'    => ['code' => 'HINCIV', 'color' => '#d97706', 'cat' => 'al_arts',    'label' => 'A/L Arts',               'periods' => 8],
            'Islamic Civilization'  => ['code' => 'ISLCIV', 'color' => '#10b981', 'cat' => 'al_arts',    'label' => 'A/L Arts',               'periods' => 8],
            'Christian Civilization'=> ['code' => 'CHRCIV', 'color' => '#fbbf24', 'cat' => 'al_arts',    'label' => 'A/L Arts',               'periods' => 8],
            'English Literature'    => ['code' => 'ENGLIT', 'color' => '#cbd5e1', 'cat' => 'al_arts',    'label' => 'A/L Arts',               'periods' => 8],
            'Geography (A/L)'       => ['code' => 'GEO-A',  'color' => '#d8b4fe', 'cat' => 'al_arts',    'label' => 'A/L Arts',               'periods' => 8],
            'Communication & Media Studies' => ['code' => 'MEDIA-A', 'color' => '#22d3ee', 'cat' => 'al_arts', 'label' => 'A/L Arts',          'periods' => 8],

            // ===== A/L COMMERCE STREAM =====
            'Economics'             => ['code' => 'ECON',  'color' => '#fb923c', 'cat' => 'al_commerce', 'label' => 'A/L Commerce',           'periods' => 8],
            'Business Studies'      => ['code' => 'BS',    'color' => '#f97316', 'cat' => 'al_commerce', 'label' => 'A/L Commerce',           'periods' => 8],
            'Accounting'            => ['code' => 'ACC',   'color' => '#ea580c', 'cat' => 'al_commerce', 'label' => 'A/L Commerce',           'periods' => 8],
            'Business Statistics'   => ['code' => 'BSTAT', 'color' => '#fdba74', 'cat' => 'al_commerce', 'label' => 'A/L Commerce',           'periods' => 8],

            // ===== A/L TECHNOLOGY STREAM =====
            'Engineering Technology'=> ['code' => 'ET',    'color' => '#64748b', 'cat' => 'al_tech',     'label' => 'A/L Technology',         'periods' => 8],
            'Biosystems Technology' => ['code' => 'BST',   'color' => '#4d7c0f', 'cat' => 'al_tech',     'label' => 'A/L Technology',         'periods' => 8],
            'Science for Technology'=> ['code' => 'SFT',   'color' => '#0f766e', 'cat' => 'al_tech',     'label' => 'A/L Technology',         'periods' => 8],

            // ===== A/L COMMON =====
            'General English'       => ['code' => 'GENG',  'color' => '#94a3b8', 'cat' => 'al_common',  'label' => 'A/L Common',             'periods' => 4],
            'General Info. Tech'    => ['code' => 'GIT',   'color' => '#cbd5e1', 'cat' => 'al_common',  'label' => 'A/L Common',             'periods' => 2],
        ];

        $models = [];
        foreach ($list as $name => $data) {
            $models[$name] = Subject::firstOrCreate(
                ['name' => $name],
                [
                    'code'            => $data['code'],
                    'color'           => $data['color'],
                    'category'        => $data['cat'],
                    'category_label'  => $data['label'],
                    'default_periods' => $data['periods'],
                    'basket_group'    => $data['basket'] ?? null,
                ]
            );
            // Update basket_group if subject already existed
            if (isset($data['basket']) && $models[$name]->basket_group !== $data['basket']) {
                $models[$name]->update(['basket_group' => $data['basket']]);
            }
        }

        echo "Subjects created: " . count($models) . PHP_EOL;
        return $models;
    }

    private function createTeachers(array $subjects): array
    {
        $staff = [
            ['Ven. Sumanasara Thero',      ['Buddhism', 'Sinhala Language'],                            'Religious Instructor', '3-I'],
            ['Mr. Anura Perera',           ['Mathematics', 'Combined Mathematics', 'Mathematics (Primary)'], 'Teacher',     '2-I'],
            ['Mrs. Kumari Silva',          ['Mathematics', 'Science', 'Environmental Studies'],          'Teacher',              '2-II'],
            ['Mr. Nimal Bandara',          ['Mathematics', 'Mathematics (Primary)'],                    'Teacher',              '2-II'],
            ['Mrs. Chandrika Jayasuriya',  ['Sinhala Language', 'History', 'Sinhala Language (Primary)'], 'Teacher',         '2-I'],
            ['Mr. Mahinda Fernando',       ['Sinhala Language', 'Geography'],                            'Teacher',              '2-II'],
            ['Dr. Asanka Weerasinghe',     ['Science', 'Biology', 'Chemistry', 'Biosystems Technology'], 'Teacher',         'Class 1'],
            ['Mr. Thilak Bandara',         ['Science', 'Physics', 'Science for Technology'],             'Teacher',              '2-I'],
            ['Mrs. Priyanka Gamage',       ['Science', 'Environmental Studies'],                         'Teacher',              '2-II'],
            ['Ms. Fathima Azwer',          ['English Language', 'General English', 'English Language (Primary)'], 'Teacher','2-II'],
            ['Mr. David Colin',            ['English Language', 'General English', 'English Literature'], 'Teacher',         '3-I'],
            ['Mrs. Padma Herath',          ['Health & Physical Education', 'Science'],                  'Teacher',              '2-II'],
            ['Mr. Dinesh Wickramasinghe',  ['ICT', 'Mathematics', 'Computer Awareness'],                 'Teacher',              '2-I'],
            ['Mrs. Ranjani Kumari',        ['History', 'Civic Education'],                              'Teacher',              '2-II'],
            ['Mr. Selvam Raj',             ['Tamil Language', 'Tamil Language (Primary)', 'Tamil Literature'], 'Teacher',    '3-I'],
            ['Mrs. Nalini Perera',         ['Eastern Music', 'Western Music', 'Creative Activities'],   'Teacher',              '3-I'],
            ['Mr. Kasun Dias',             ['Art', 'Dancing', 'Play Activities'],                       'Teacher',              '3-I'],
            ['Ms. Lakshmi De Silva',       ['Civic Education', 'Geography', 'History'],                 'Teacher',              '2-II'],
            ['Mr. Jerome Peiris',          ['Catholicism', 'English Language'],                         'Teacher',              '3-I'],
            ['Mrs. Wasana Herath',         ['Agriculture & Food Tech', 'Science', 'Agricultural Science'], 'Teacher',        '2-II'],
            ['Mrs. Sriya Wijesinghe',      ['Home Economics'],                                          'Teacher',              '3-I'],
            ['Mr. Ruwan Rathnayake',       ['Crafts', 'Art', 'Design & Technology'],                    'Teacher',              '3-II'],
            ['Mrs. Dilrukshi Karunaratne', ['Drama & Theatre', 'Dancing', 'Play Activities'],           'Teacher',              '3-I'],
            ['Mr. Harsha Samarasinghe',    ['Business & Accounting Studies', 'Business Studies'],       'Teacher',              '2-I'],
            ['Mrs. Manel Jayawardena',     ['Economics', 'Accounting'],                                 'Teacher',              '2-I'],
            ['Mr. Prasanna Dissanayake',   ['Political Science', 'History', 'Logic & Scientific Method'], 'Teacher',        '2-II'],
            ['Mrs. Anusha Gunasekara',     ['Sinhala Literature', 'Sinhala Language'],                  'Teacher',              '2-I'],
            ['Mr. Sampath Ekanayake',      ['Biology', 'Science'],                                      'Teacher',              '2-I'],
            ['Mrs. Renuka Wijesekara',     ['Chemistry', 'Science'],                                    'Teacher',              '2-II'],
            ['Mr. Chaminda Rajapaksha',    ['Physics', 'Mathematics', 'Engineering Technology'],        'Teacher',              '2-I'],
            // Additional teachers for better coverage
            ['Mrs. Nimali Pathirana',      ['Buddhism', 'Buddhist Civilization', 'History'],             'Teacher',              '2-II'],
            ['Mr. Ajith Kumara',           ['Geography (A/L)', 'Geography', 'Civic Education'],          'Teacher',              '2-II'],
            ['Mrs. Sandya Perera',         ['English Language'],                                         'Teacher',              '3-I'],
            ['Mr. Lalith Gamage',          ['Mathematics', 'ICT'],                                      'Teacher',              '2-I'],
            ['Mrs. Pushpa Kumari',         ['Home Economics', 'Agriculture & Food Tech'],               'Teacher',              '3-I'],
            // Library teacher
            ['Mrs. Anoma Wickramasinghe',  ['Library', 'Library (Secondary)'],                          'Librarian',            '3-II'],
        ];

        $teacherModels = [];
        foreach ($staff as $idx => $data) {
            [$name, $tSubjects, $designation, $serviceGrade] = $data;

            $teacher = Teacher::firstOrCreate(
                ['full_name' => $name],
                [
                    'email'             => strtolower(preg_replace('/[^a-z]/', '', $name)) . '@school.local',
                    'subject'           => $tSubjects,
                    'employee_id'       => 'EMP-' . str_pad($idx + 1, 4, '0', STR_PAD_LEFT),
                    'nic'               => rand(70, 99) . rand(1000000, 9999999) . 'V',
                    'gender'            => str_starts_with($name, 'Mr.') || str_starts_with($name, 'Ven.') || str_starts_with($name, 'Dr.') ? 'Male' : 'Female',
                    'designation'       => $designation,
                    'service_grade'     => $serviceGrade,
                    'phone'             => '07' . rand(10000000, 99999999),
                    'appointment_date'  => Carbon::now()->subYears(rand(2, 20))->format('Y-m-d'),
                    'date_joined_school'=> Carbon::now()->subYears(rand(1, 15))->format('Y-m-d'),
                    'address'           => 'Rajagalathanna, Ampara',
                    'status'            => 'Active',
                ]
            );

            $subjectIds = [];
            foreach ($tSubjects as $sName) {
                if (isset($subjects[$sName])) {
                    $subjectIds[] = $subjects[$sName]->id;
                }
            }
            $teacher->subjects()->sync($subjectIds);
            $teacherModels[] = ['model' => $teacher, 'subjects' => $tSubjects];
        }

        echo "Teachers created: " . count($teacherModels) . PHP_EOL;
        return $teacherModels;
    }

    /**
     * Assign O/L curriculum for grades 6-11.
     * ALL basket subjects are added to grade_subject pivot (visible in workload).
     * Each class gets ALL core + DIFFERENT basket subject selections (for timetable testing).
     */
    private function assignOlCurriculum($grade, $classes, $subjects, $teachers): void
    {
        $gradeLevel = (int) $grade->level;

        // ============================================================
        // EDUCATION MINISTRY STANDARD PERIOD ALLOCATION
        // Grades 6-9: ALL subjects mandatory, NO baskets
        // Grades 10-11: Core + 3 Baskets (one subject per basket per class)
        // ============================================================

        if ($gradeLevel >= 6 && $gradeLevel <= 9) {
            // GRADES 6-9: All subjects are mandatory for every class
            // Ministry standard: Religion 2, First Lang 5, English 5, Math 5,
            // Science 5, History 2, Geography 2, Civic Ed 2,
            // Applied Technical Skill 3, Aesthetic 3, Second Lang 2, Health & PE 2
            // + Library 1, Non-Allocated 1 = 40 total

            // Core subjects assigned to ALL classes (same subject, same periods)
            $coreSubjects = [
                'Buddhism'                    => 2,
                'Sinhala Language'            => 5,
                'English Language'            => 5,
                'Mathematics'                 => 5,
                'Science'                     => 5,
                'History'                     => 2,
                'Geography'                   => 2,
                'Civic Education'             => 2,
                'Tamil Language'              => 2,  // Second Language
                'Health & Physical Education' => 2,
                'Library (Secondary)'         => 1,  // Library period
            ];
            // Subtotal: 2+5+5+5+5+2+2+2+2+2+1 = 33

            // Aesthetic subjects (3 periods) - each class picks ONE
            // Music (Eastern/Western), Art, Dancing, Drama & Theatre
            $aestheticSubjects = [
                'Eastern Music', 'Western Music', 'Art', 'Dancing', 'Drama & Theatre',
            ];

            // Applied Technical Skill subjects (3 periods) - each class picks ONE
            // Design & Technology, Home Economics, Agriculture & Food Tech
            $technicalSubjects = [
                'Design & Technology', 'Home Economics', 'Agriculture & Food Tech',
            ];

            // Per-class selections for variety
            $aestheticPerClass = ['A' => 'Art', 'B' => 'Eastern Music', 'C' => 'Dancing'];
            $technicalPerClass = ['A' => 'Design & Technology', 'B' => 'Home Economics', 'C' => 'Agriculture & Food Tech'];

            // Register ALL core subjects in grade_subject pivot
            foreach ($coreSubjects as $subName => $periods) {
                $subject = $subjects[$subName] ?? null;
                if (!$subject) continue;
                $grade->subjects()->syncWithoutDetaching([
                    $subject->id => ['periods_per_week' => $periods, 'is_mandatory' => true]
                ]);
            }

            // Register ALL aesthetic options in grade_subject pivot (for workload visibility)
            foreach ($aestheticSubjects as $subName) {
                $subject = $subjects[$subName] ?? null;
                if (!$subject) continue;
                $grade->subjects()->syncWithoutDetaching([
                    $subject->id => ['periods_per_week' => 3, 'is_mandatory' => true]
                ]);
            }

            // Register ALL technical options in grade_subject pivot
            foreach ($technicalSubjects as $subName) {
                $subject = $subjects[$subName] ?? null;
                if (!$subject) continue;
                $grade->subjects()->syncWithoutDetaching([
                    $subject->id => ['periods_per_week' => 3, 'is_mandatory' => true]
                ]);
            }

            // Assign core subjects to ALL classes
            foreach ($coreSubjects as $subName => $periods) {
                $subject = $subjects[$subName] ?? null;
                if (!$subject) continue;
                foreach ($classes as $section => $cls) {
                    $teacher = $this->findTeacher($subName, $teachers);
                    if ($teacher) {
                        $this->createAllocation($cls, $subject, $teacher['model'], $grade);
                    }
                }
            }

            // Assign per-class aesthetic subject (ONE per class, 3 periods)
            foreach ($classes as $section => $cls) {
                $aestheticName = $aestheticPerClass[$section] ?? $aestheticPerClass['A'];
                $subject = $subjects[$aestheticName] ?? null;
                if (!$subject) continue;
                $teacher = $this->findTeacher($aestheticName, $teachers);
                if ($teacher) {
                    $this->createAllocation($cls, $subject, $teacher['model'], $grade);
                }
            }

            // Assign per-class technical subject (ONE per class, 3 periods)
            foreach ($classes as $section => $cls) {
                $technicalName = $technicalPerClass[$section] ?? $technicalPerClass['A'];
                $subject = $subjects[$technicalName] ?? null;
                if (!$subject) continue;
                $teacher = $this->findTeacher($technicalName, $teachers);
                if ($teacher) {
                    $this->createAllocation($cls, $subject, $teacher['model'], $grade);
                }
            }
            // Total per class: 33 (core) + 3 (aesthetic) + 3 (technical) = 39 (+1 Non-Allocated = 40)
        } else {
            // GRADES 10-11: Core subjects + 3 Basket subjects per class
            // Ministry standard: Religion 2, First Lang 5, English 5, Math 6,
            // Science 6/3, History 3, Basket×3 = 9, Library 1, Non-Allocated 3 = 40
            $coreSubjects = [
                'Buddhism'            => 2,
                'Sinhala Language'    => 5,
                'English Language'    => 5,
                'Mathematics'         => 6,
                'Science'             => ($gradeLevel == 10) ? 6 : 3,
                'History'             => 3,
                'Library (Secondary)' => 1,  // Library period
            ];
            // Gr10: 2+5+5+6+6+3+1 = 28 + 9 baskets = 37 (+3 Non-Allocated = 40)
            // Gr11: 2+5+5+6+3+3+1 = 25 + 9 baskets = 34 (+6 Non-Allocated = 40)

            // ALL basket subjects — registered in grade_subject pivot for workload visibility
            $allBasket1 = ['Geography' => 3, 'Civic Education' => 3, 'Tamil Language' => 3, 'Business & Accounting Studies' => 3];
            $allBasket2 = ['Eastern Music' => 3, 'Western Music' => 3, 'Art' => 3, 'Dancing' => 3, 'Drama & Theatre' => 3];
            $allBasket3 = ['ICT' => 3, 'Health & Physical Education' => 3, 'Agriculture & Food Tech' => 3, 'Home Economics' => 3, 'Design & Technology' => 3];

            // Register ALL subjects (core + all baskets) in grade_subject pivot
            $allSubjects = array_merge($coreSubjects, $allBasket1, $allBasket2, $allBasket3);
            foreach ($allSubjects as $subName => $periods) {
                $subject = $subjects[$subName] ?? null;
                if (!$subject) continue;
                $grade->subjects()->syncWithoutDetaching([
                    $subject->id => ['periods_per_week' => $periods, 'is_mandatory' => isset($coreSubjects[$subName])]
                ]);
            }

            // Per-class basket selections — DIFFERENT per class
            $basketPerClass = [
                'A' => ['Geography', 'Art', 'ICT'],
                'B' => ['Civic Education', 'Eastern Music', 'Health & Physical Education'],
                'C' => ['Business & Accounting Studies', 'Dancing', 'Agriculture & Food Tech'],
            ];

            // Assign core subjects to ALL classes
            foreach ($coreSubjects as $subName => $periods) {
                $subject = $subjects[$subName] ?? null;
                if (!$subject) continue;
                foreach ($classes as $section => $cls) {
                    $teacher = $this->findTeacher($subName, $teachers);
                    if ($teacher) {
                        $this->createAllocation($cls, $subject, $teacher['model'], $grade);
                    }
                }
            }

            // Assign basket subjects PER CLASS (one per basket)
            foreach ($classes as $section => $cls) {
                $basketNames = $basketPerClass[$section] ?? $basketPerClass['A'];
                foreach ($basketNames as $subName) {
                    $subject = $subjects[$subName] ?? null;
                    if (!$subject) continue;
                    $teacher = $this->findTeacher($subName, $teachers);
                    if ($teacher) {
                        $this->createAllocation($cls, $subject, $teacher['model'], $grade);
                    }
                }
            }
        }
    }

    private function assignAlCurriculum($grade, $sciClass, $artsClass, $commClass, $techClass, $subjects, $teachers): void
    {
        // EDUCATION MINISTRY STANDARD: A/L Period Allocation
        // 3 Main Subjects × 10 = 30 periods
        // General English = 6 periods
        // GIT = 2 (Gr 12) / 0 (Gr 13)
        // Non-Allocated = 2 (Gr 12) / 4 (Gr 13)
        // Total = 40

        $gradeLevel = (int) $grade->level;

        $streams = [
            'science' => [
                'class'    => $sciClass,
                'subjects' => ['Biology' => 10, 'Chemistry' => 10, 'Physics' => 10, 'General English' => 6],
            ],
            'arts' => [
                'class'    => $artsClass,
                'subjects' => ['Sinhala Literature' => 10, 'History' => 10, 'Political Science' => 10, 'General English' => 6],
            ],
            'commerce' => [
                'class'    => $commClass,
                'subjects' => ['Business Studies' => 10, 'Economics' => 10, 'Accounting' => 10, 'General English' => 6],
            ],
            'tech' => [
                'class'    => $techClass,
                'subjects' => ['Engineering Technology' => 10, 'Science for Technology' => 10, 'Biosystems Technology' => 10, 'General English' => 6],
            ],
        ];

        // Add GIT for Grade 12 only
        if ($gradeLevel == 12) {
            $gitSubject = $subjects['General Info. Tech'] ?? null;
            if ($gitSubject) {
                $grade->subjects()->syncWithoutDetaching([
                    $gitSubject->id => ['periods_per_week' => 2]
                ]);
                // Add GIT to all A/L classes
                foreach ([$sciClass, $artsClass, $commClass, $techClass] as $cls) {
                    $teacher = $this->findTeacher('General Info. Tech', $teachers);
                    if ($teacher) {
                        $this->createAllocation($cls, $gitSubject, $teacher['model'], $grade);
                    }
                }
            }
        }

        foreach ($streams as $streamName => $stream) {
            foreach ($stream['subjects'] as $subName => $periods) {
                if (!isset($subjects[$subName])) continue;
                $sub = $subjects[$subName];

                $grade->subjects()->syncWithoutDetaching([
                    $sub->id => ['periods_per_week' => $periods]
                ]);

                $teacher = $this->findTeacher($subName, $teachers);
                if ($teacher) {
                    $this->createAllocation($stream['class'], $sub, $teacher['model'], $grade);
                }
            }
        }
    }

    private function createStudents(array $grades): void
    {
        $maleFirst = [
            'Kamal', 'Nimal', 'Sunil', 'Anura', 'Dinesh', 'Chaminda', 'Prasanna', 'Ruwan',
            'Lakmal', 'Janaka', 'Sampath', 'Ananda', 'Chandana', 'Mahesh', 'Nishantha',
            'Suresh', 'Dhammika', 'Piyadasa', 'Thilak', 'Vimal', 'Sanjaya', 'Gamini',
            'Roshan', 'Isuru', 'Dilip', 'Priyantha', 'Sudesh', 'Kasun', 'Harsha', 'Naveen',
            'Asanka', 'Chathura', 'Nuwan', 'Shanaka', 'Lahiru', 'Ishan', 'Ravindu', 'Tharaka',
            'Hasitha', 'Ashan', 'Buddhika', 'Dhananjaya', 'Eranga', 'Gayan', 'Heshan',
        ];
        $femaleFirst = [
            'Samanthi', 'Kumari', 'Nadeesha', 'Sanduni', 'Hiruni', 'Pavithra', 'Nilanthi',
            'Kamala', 'Dilhani', 'Shirani', 'Surangi', 'Menaka', 'Ruwanthi', 'Chandrika',
            'Lakshika', 'Ayesha', 'Nimsha', 'Shanika', 'Senuri', 'Dinithra', 'Kavindi',
            'Hasini', 'Sachini', 'Nethini', 'Viduli', 'Dhanushi', 'Madhushika', 'Thilini',
            'Sandamali', 'Anuradha', 'Chathurika', 'Dilini', 'Erandi', 'Gayathri', 'Hansani',
            'Ishara', 'Jalini', 'Kalani', 'Lasanthi', 'Malini', 'Nadeeka', 'Piumini',
        ];
        $lastNames = [
            'Perera', 'Silva', 'Bandara', 'Jayawardena', 'Wijesinghe', 'Gunawardena', 'Rathnayake',
            'De Silva', 'Fernando', 'Gamage', 'Weerasinghe', 'Ekanayake', 'Herath', 'Karunaratne',
            'Dissanayake', 'Senaratne', 'Abewardena', 'Kulatilaka', 'Samarasinghe', 'Jayasekara',
            'Liyanage', 'Premadasa', 'Rajapaksha', 'Senanayake', 'Wickramasinghe', 'Pathirana',
            'Kumara', 'Mendis', 'Gunasekara', 'Munasinghe',
        ];
        $addresses = [
            'Rajagalathanna, Padiyathalawa', 'Padiyathalawa Town, Ampara', 'Uhana, Ampara',
            'Dehiattakandiya, Ampara', 'Maha Oya, Ampara', 'Gal Oya Junction, Ampara',
            'Ampara Town', 'Inginiyagala, Ampara', 'Damana, Ampara',
            'Hingurana, Ampara', 'Mahaoya, Ampara', 'Senarathwela, Padiyathalawa',
            'Wewgama, Padiyathalawa', 'Koknahara, Ampara', 'Namaloya, Ampara',
        ];

        $idx = 0;

        foreach ($grades as $level => $grade) {
            if ($level > 13) continue;

            $perClass = match (true) {
                $level <= 8  => 42,
                $level <= 11 => 38,
                default      => 28,
            };

            $classes = SchoolClass::where('grade_id', $grade->id)->get();
            foreach ($classes as $cls) {
                for ($s = 1; $s <= $perClass; $s++) {
                    $idx++;
                    $gender = ($s % 2 === 0) ? 'Female' : 'Male';
                    $first = $gender === 'Male'
                        ? $maleFirst[array_rand($maleFirst)]
                        : $femaleFirst[array_rand($femaleFirst)];
                    $last = $lastNames[array_rand($lastNames)];
                    $parentFirst = $maleFirst[array_rand($maleFirst)];

                    Student::firstOrCreate(
                        ['index_number' => 'STU-' . str_pad($idx, 5, '0', STR_PAD_LEFT)],
                        [
                            'full_name'      => "{$first} {$last}",
                            'gender'         => $gender,
                            'dob'            => Carbon::now()->subYears($level + 4)->subMonths(rand(0, 11))->subDays(rand(0, 28))->format('Y-m-d'),
                            'admission_date' => Carbon::now()->subYears($level - 5)->subMonths(rand(0, 3))->format('Y-m-d'),
                            'grade'          => (string) $level,
                            'class'          => $cls->name,
                            'guardian_name'    => "{$parentFirst} {$last}",
                            'contact_number' => '07' . rand(10000000, 99999999),
                            'address'        => $addresses[array_rand($addresses)],
                            'status'         => 'Active',
                        ]
                    );
                }
            }
        }

        echo "Students seeded: {$idx}" . PHP_EOL;
    }

    private function assignPrimaryCurriculum($grade, $classes, $subjects, $teachers): void
    {
        $primary = [
            'Mathematics (Primary)' => 5,
            'Sinhala Language (Primary)' => 5,
            'Tamil Language (Primary)' => 5,
            'English Language (Primary)' => 5,
            'Environmental Studies' => 5,
            'Religion (Primary)' => 2,
            'Play Activities' => 3,
            'Creative Activities' => 3,
            'Life Skills' => 3,
            'Computer Awareness' => 2,
            'Library' => 1,
        ];

        foreach ($primary as $subName => $periods) {
            $sub = $subjects[$subName] ?? null;
            if (!$sub) continue;

            $grade->subjects()->syncWithoutDetaching([
                $sub->id => ['periods_per_week' => $periods, 'is_mandatory' => true]
            ]);

            foreach ($classes as $cls) {
                // In primary, usually one teacher teaches many subjects, but for this system we verify subject coverage
                $teacher = $this->findTeacher($subName, $teachers);
                if ($teacher) {
                    $this->createAllocation($cls, $sub, $teacher['model'], $grade);
                }
            }
        }
    }

    private function findTeacher(string $subjectName, array $teachersList): ?array
    {
        $shuffled = $teachersList;
        shuffle($shuffled);
        foreach ($shuffled as $t) {
            if (in_array($subjectName, $t['subjects'])) {
                return $t;
            }
        }
        return null;
    }

    private function createAllocation($class, $subject, $teacher, $grade): void
    {
        ClassSubjectTeacher::updateOrCreate(
            ['class_id' => $class->id, 'subject_id' => $subject->id],
            ['teacher_id' => $teacher->id]
        );

        Allocation::updateOrCreate(
            [
                'grade'        => (string) $grade->level,
                'class_name'   => $class->name,
                'subject_name' => $subject->name
            ],
            ['teacher_id' => $teacher->id]
        );
    }
}
