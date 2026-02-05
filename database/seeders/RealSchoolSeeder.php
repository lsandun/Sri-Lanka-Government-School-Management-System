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

            // 4. Grades (6-13)
            $grades = [];
            for ($i = 6; $i <= 13; $i++) {
                $grades[$i] = Grade::firstOrCreate(
                    ['level' => $i],
                    ['name' => "Grade $i"]
                );
            }

            // 5. Subjects
            $subjects = $this->createSubjects();

            // 6. Teachers
            $teachers = $this->createTeachers($subjects);

            // 7. O/L Classes & Curriculum (Grades 6-11) with VARIED basket subjects per class
            for ($g = 6; $g <= 11; $g++) {
                $grade = $grades[$g];
                $classes = [];
                foreach (['A', 'B', 'C'] as $section) {
                    $classes[$section] = SchoolClass::firstOrCreate(
                        ['grade_id' => $grade->id, 'name' => "{$g}-{$section}"]
                    );
                }
                $this->assignOlCurriculum($grade, $classes, $subjects, $teachers);
            }

            // 8. A/L Classes & Curriculum (Grades 12-13)
            foreach ([12, 13] as $g) {
                $grade = $grades[$g];
                $sciClass = SchoolClass::firstOrCreate(['grade_id' => $grade->id, 'name' => "{$g}-Science"]);
                $artsClass = SchoolClass::firstOrCreate(['grade_id' => $grade->id, 'name' => "{$g}-Arts"]);
                $commClass = SchoolClass::firstOrCreate(['grade_id' => $grade->id, 'name' => "{$g}-Commerce"]);
                $this->assignAlCurriculum($grade, $sciClass, $artsClass, $commClass, $subjects, $teachers);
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
        $slots = [
            ['slot_number' => 1, 'start_time' => '07:30', 'end_time' => '07:50', 'is_assembly' => true, 'is_break' => false, 'label' => 'Assembly'],
            ['slot_number' => 2, 'start_time' => '07:50', 'end_time' => '08:30', 'is_assembly' => false, 'is_break' => false, 'label' => 'Period 1'],
            ['slot_number' => 3, 'start_time' => '08:30', 'end_time' => '09:10', 'is_assembly' => false, 'is_break' => false, 'label' => 'Period 2'],
            ['slot_number' => 4, 'start_time' => '09:10', 'end_time' => '09:50', 'is_assembly' => false, 'is_break' => false, 'label' => 'Period 3'],
            ['slot_number' => 5, 'start_time' => '09:50', 'end_time' => '10:10', 'is_assembly' => false, 'is_break' => true, 'label' => 'Interval'],
            ['slot_number' => 6, 'start_time' => '10:10', 'end_time' => '10:50', 'is_assembly' => false, 'is_break' => false, 'label' => 'Period 4'],
            ['slot_number' => 7, 'start_time' => '10:50', 'end_time' => '11:30', 'is_assembly' => false, 'is_break' => false, 'label' => 'Period 5'],
            ['slot_number' => 8, 'start_time' => '11:30', 'end_time' => '12:10', 'is_assembly' => false, 'is_break' => false, 'label' => 'Period 6'],
            ['slot_number' => 9, 'start_time' => '12:10', 'end_time' => '12:30', 'is_assembly' => false, 'is_break' => true, 'label' => 'Lunch'],
            ['slot_number' => 10, 'start_time' => '12:30', 'end_time' => '13:10', 'is_assembly' => false, 'is_break' => false, 'label' => 'Period 7'],
            ['slot_number' => 11, 'start_time' => '13:10', 'end_time' => '13:30', 'is_assembly' => false, 'is_break' => false, 'label' => 'Period 8'],
        ];

        foreach ($slots as $slot) {
            TimeSlot::firstOrCreate(
                ['slot_number' => $slot['slot_number']],
                $slot
            );
        }
    }

    private function createSubjects(): array
    {
        $list = [
            // ===== CORE SUBJECTS (Grades 6-11 O/L) =====
            'Buddhism'              => ['code' => 'BUD',   'color' => '#fcd34d', 'cat' => 'core',     'label' => 'Core Subjects',            'periods' => 2],
            'Catholicism'           => ['code' => 'RC',    'color' => '#fbbf24', 'cat' => 'core',     'label' => 'Core Subjects',            'periods' => 2],
            'Islam'                 => ['code' => 'ISL',   'color' => '#f59e0b', 'cat' => 'core',     'label' => 'Core Subjects',            'periods' => 2],
            'Hinduism'              => ['code' => 'HIN',   'color' => '#d97706', 'cat' => 'core',     'label' => 'Core Subjects',            'periods' => 2],
            'Sinhala Language'      => ['code' => 'SIN',   'color' => '#fca5a5', 'cat' => 'core',     'label' => 'Core Subjects',            'periods' => 5],
            'Mathematics'           => ['code' => 'MATH',  'color' => '#93c5fd', 'cat' => 'core',     'label' => 'Core Subjects',            'periods' => 6],
            'Science'               => ['code' => 'SCI',   'color' => '#86efac', 'cat' => 'core',     'label' => 'Core Subjects',            'periods' => 5],
            'English Language'      => ['code' => 'ENG',   'color' => '#cbd5e1', 'cat' => 'core',     'label' => 'Core Subjects',            'periods' => 4],
            'History'               => ['code' => 'HIS',   'color' => '#fdba74', 'cat' => 'core',     'label' => 'Core Subjects',            'periods' => 2],

            // ===== BASKET I — Category I (Social / Language) =====
            'Geography'             => ['code' => 'GEO',   'color' => '#d8b4fe', 'cat' => 'basket_1', 'label' => 'Basket I (Category I)',    'periods' => 3],
            'Civic Education'       => ['code' => 'CIV',   'color' => '#c4b5fd', 'cat' => 'basket_1', 'label' => 'Basket I (Category I)',    'periods' => 3],
            'Tamil Language'        => ['code' => 'TAM',   'color' => '#a78bfa', 'cat' => 'basket_1', 'label' => 'Basket I (Category I)',    'periods' => 3],
            'Business & Accounting' => ['code' => 'BAS',   'color' => '#8b5cf6', 'cat' => 'basket_1', 'label' => 'Basket I (Category I)',    'periods' => 3],

            // ===== BASKET II — Category II (Aesthetic) =====
            'Eastern Music'         => ['code' => 'MUS-E', 'color' => '#f9a8d4', 'cat' => 'basket_2', 'label' => 'Basket II (Category II)',  'periods' => 3],
            'Western Music'         => ['code' => 'MUS-W', 'color' => '#f472b6', 'cat' => 'basket_2', 'label' => 'Basket II (Category II)',  'periods' => 3],
            'Art'                   => ['code' => 'ART',   'color' => '#fb7185', 'cat' => 'basket_2', 'label' => 'Basket II (Category II)',  'periods' => 3],
            'Dancing'               => ['code' => 'DAN',   'color' => '#e879f9', 'cat' => 'basket_2', 'label' => 'Basket II (Category II)',  'periods' => 3],
            'Drama & Theatre'       => ['code' => 'DRA',   'color' => '#d946ef', 'cat' => 'basket_2', 'label' => 'Basket II (Category II)',  'periods' => 3],

            // ===== BASKET III — Category III (Technical / Practical) =====
            'ICT'                   => ['code' => 'ICT',   'color' => '#67e8f9', 'cat' => 'basket_3', 'label' => 'Basket III (Category III)','periods' => 3],
            'Health & Physical Ed.' => ['code' => 'HPE',   'color' => '#4ade80', 'cat' => 'basket_3', 'label' => 'Basket III (Category III)','periods' => 3],
            'Agriculture & Food Tech' => ['code' => 'AGRI', 'color' => '#a3e635', 'cat' => 'basket_3', 'label' => 'Basket III (Category III)','periods' => 3],
            'Home Economics'        => ['code' => 'HOME',  'color' => '#84cc16', 'cat' => 'basket_3', 'label' => 'Basket III (Category III)','periods' => 3],
            'Crafts'                => ['code' => 'CRAFT', 'color' => '#65a30d', 'cat' => 'basket_3', 'label' => 'Basket III (Category III)','periods' => 3],

            // ===== A/L SCIENCE STREAM =====
            'Biology'               => ['code' => 'BIO',   'color' => '#86efac', 'cat' => 'al_science',  'label' => 'A/L Science',           'periods' => 8],
            'Physics'               => ['code' => 'PHY',   'color' => '#60a5fa', 'cat' => 'al_science',  'label' => 'A/L Science',           'periods' => 8],
            'Chemistry'             => ['code' => 'CHEM',  'color' => '#34d399', 'cat' => 'al_science',  'label' => 'A/L Science',           'periods' => 8],
            'Combined Mathematics'  => ['code' => 'CMATH', 'color' => '#818cf8', 'cat' => 'al_science',  'label' => 'A/L Science',           'periods' => 8],

            // ===== A/L ARTS STREAM =====
            'Sinhala Literature'    => ['code' => 'SINLIT','color' => '#fca5a5', 'cat' => 'al_arts',     'label' => 'A/L Arts',               'periods' => 8],
            'Political Science'     => ['code' => 'POLS',  'color' => '#c084fc', 'cat' => 'al_arts',     'label' => 'A/L Arts',               'periods' => 8],

            // ===== A/L COMMERCE STREAM =====
            'Economics'             => ['code' => 'ECON',  'color' => '#fb923c', 'cat' => 'al_commerce', 'label' => 'A/L Commerce',           'periods' => 8],
            'Business Studies'      => ['code' => 'BS',    'color' => '#f97316', 'cat' => 'al_commerce', 'label' => 'A/L Commerce',           'periods' => 8],
            'Accounting'            => ['code' => 'ACC',   'color' => '#ea580c', 'cat' => 'al_commerce', 'label' => 'A/L Commerce',           'periods' => 8],

            // ===== A/L COMMON =====
            'General English'       => ['code' => 'GENG',  'color' => '#94a3b8', 'cat' => 'al_common',  'label' => 'A/L Common',             'periods' => 4],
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
                ]
            );
        }

        echo "Subjects created: " . count($models) . PHP_EOL;
        return $models;
    }

    private function createTeachers(array $subjects): array
    {
        $staff = [
            ['Ven. Sumanasara Thero',      ['Buddhism', 'Sinhala Language'],                            'Religious Instructor', '3-I'],
            ['Mr. Anura Perera',           ['Mathematics', 'Combined Mathematics'],                     'Teacher',              '2-I'],
            ['Mrs. Kumari Silva',          ['Mathematics', 'Science'],                                  'Teacher',              '2-II'],
            ['Mr. Nimal Bandara',          ['Mathematics'],                                             'Teacher',              '2-II'],
            ['Mrs. Chandrika Jayasuriya',  ['Sinhala Language', 'History'],                             'Teacher',              '2-I'],
            ['Mr. Mahinda Fernando',       ['Sinhala Language', 'Geography'],                            'Teacher',              '2-II'],
            ['Dr. Asanka Weerasinghe',     ['Science', 'Biology', 'Chemistry'],                         'Teacher',              'Class 1'],
            ['Mr. Thilak Bandara',         ['Science', 'Physics'],                                      'Teacher',              '2-I'],
            ['Mrs. Priyanka Gamage',       ['Science'],                                                 'Teacher',              '2-II'],
            ['Ms. Fathima Azwer',          ['English Language', 'General English'],                     'Teacher',              '2-II'],
            ['Mr. David Colin',            ['English Language', 'General English'],                     'Teacher',              '3-I'],
            ['Mrs. Padma Herath',          ['Health & Physical Ed.', 'Science'],                        'Teacher',              '2-II'],
            ['Mr. Dinesh Wickramasinghe',  ['ICT', 'Mathematics'],                                    'Teacher',              '2-I'],
            ['Mrs. Ranjani Kumari',        ['History', 'Civic Education'],                              'Teacher',              '2-II'],
            ['Mr. Selvam Raj',             ['Tamil Language'],                                          'Teacher',              '3-I'],
            ['Mrs. Nalini Perera',         ['Eastern Music', 'Western Music'],                          'Teacher',              '3-I'],
            ['Mr. Kasun Dias',             ['Art', 'Dancing'],                                          'Teacher',              '3-I'],
            ['Ms. Lakshmi De Silva',       ['Civic Education', 'Geography', 'History'],                 'Teacher',              '2-II'],
            ['Mr. Jerome Peiris',          ['Catholicism', 'English Language'],                         'Teacher',              '3-I'],
            ['Mrs. Wasana Herath',         ['Agriculture & Food Tech', 'Science'],                      'Teacher',              '2-II'],
            ['Mrs. Sriya Wijesinghe',      ['Home Economics'],                                          'Teacher',              '3-I'],
            ['Mr. Ruwan Rathnayake',       ['Crafts', 'Art'],                                           'Teacher',              '3-II'],
            ['Mrs. Dilrukshi Karunaratne', ['Drama & Theatre', 'Dancing'],                              'Teacher',              '3-I'],
            ['Mr. Harsha Samarasinghe',    ['Business & Accounting', 'Business Studies'],               'Teacher',              '2-I'],
            ['Mrs. Manel Jayawardena',     ['Economics', 'Accounting'],                                 'Teacher',              '2-I'],
            ['Mr. Prasanna Dissanayake',   ['Political Science', 'History'],                            'Teacher',              '2-II'],
            ['Mrs. Anusha Gunasekara',     ['Sinhala Literature', 'Sinhala Language'],                  'Teacher',              '2-I'],
            ['Mr. Sampath Ekanayake',      ['Biology', 'Science'],                                      'Teacher',              '2-I'],
            ['Mrs. Renuka Wijesekara',     ['Chemistry', 'Science'],                                    'Teacher',              '2-II'],
            ['Mr. Chaminda Rajapaksha',    ['Physics', 'Mathematics'],                                  'Teacher',              '2-I'],
            // Additional teachers for better coverage
            ['Mrs. Nimali Pathirana',      ['Buddhism', 'History'],                                     'Teacher',              '2-II'],
            ['Mr. Ajith Kumara',           ['Geography', 'Civic Education'],                            'Teacher',              '2-II'],
            ['Mrs. Sandya Perera',         ['English Language'],                                         'Teacher',              '3-I'],
            ['Mr. Lalith Gamage',          ['Mathematics', 'ICT'],                                      'Teacher',              '2-I'],
            ['Mrs. Pushpa Kumari',         ['Home Economics', 'Agriculture & Food Tech'],               'Teacher',              '3-I'],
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
        // Core subjects — same for ALL classes
        $coreSubjects = [
            'Buddhism'         => 2,
            'Sinhala Language' => 5,
            'Mathematics'      => 6,
            'Science'          => 5,
            'English Language'  => 4,
            'History'          => 2,
        ];

        // ALL basket subjects — registered in grade_subject pivot for workload visibility
        $allBasket1 = ['Geography' => 3, 'Civic Education' => 3, 'Tamil Language' => 3, 'Business & Accounting' => 3];
        $allBasket2 = ['Eastern Music' => 3, 'Western Music' => 3, 'Art' => 3, 'Dancing' => 3, 'Drama & Theatre' => 3];
        $allBasket3 = ['ICT' => 3, 'Health & Physical Ed.' => 3, 'Agriculture & Food Tech' => 3, 'Home Economics' => 3, 'Crafts' => 3];

        // Register ALL subjects (core + all baskets) in grade_subject pivot
        $allSubjects = array_merge($coreSubjects, $allBasket1, $allBasket2, $allBasket3);
        foreach ($allSubjects as $subName => $periods) {
            $subject = $subjects[$subName] ?? null;
            if (!$subject) continue;
            $grade->subjects()->syncWithoutDetaching([
                $subject->id => ['periods_per_week' => $periods, 'is_mandatory' => isset($coreSubjects[$subName])]
            ]);
        }

        // Per-class basket selections — DIFFERENT per class for manual testing
        // Class A: Geography + Art + ICT
        // Class B: Civic Education + Eastern Music + Health & PE
        // Class C: Business & Accounting + Dancing + Agriculture
        $basketPerClass = [
            'A' => ['Geography', 'Art', 'ICT'],
            'B' => ['Civic Education', 'Eastern Music', 'Health & Physical Ed.'],
            'C' => ['Business & Accounting', 'Dancing', 'Agriculture & Food Tech'],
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

        // Assign basket subjects PER CLASS (different selections)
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

    private function assignAlCurriculum($grade, $sciClass, $artsClass, $commClass, $subjects, $teachers): void
    {
        $streams = [
            'science' => [
                'class'    => $sciClass,
                'subjects' => ['Biology' => 8, 'Chemistry' => 8, 'Physics' => 8, 'General English' => 4],
            ],
            'arts' => [
                'class'    => $artsClass,
                'subjects' => ['Sinhala Literature' => 8, 'History' => 8, 'Political Science' => 8, 'General English' => 4],
            ],
            'commerce' => [
                'class'    => $commClass,
                'subjects' => ['Business Studies' => 8, 'Economics' => 8, 'Accounting' => 8, 'General English' => 4],
            ],
        ];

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
