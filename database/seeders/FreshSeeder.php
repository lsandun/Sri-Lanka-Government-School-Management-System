<?php

namespace Database\Seeders;

use App\Models\User;
use App\Models\Subject;
use App\Models\Grade;
use App\Models\SchoolClass;
use App\Models\AcademicYear;
use App\Models\WeekDay;
use App\Models\SystemSetting;
use App\Services\TimeSlotGenerator;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class FreshSeeder extends Seeder
{
    /**
     * Seed the application's database for a FRESH start.
     * Includes: users, settings, subjects, grades, classes, curriculum, time slots.
     * Does NOT include: teachers, students (imported via Google Sheets).
     */
    public function run(): void
    {
        // 1. Create Default Users
        User::firstOrCreate(
            ['email' => 'admin@school.local'],
            [
                'name' => 'Principal',
                'password' => Hash::make('admin123'),
                'role' => 'admin',
                'is_active' => true,
                'email_verified_at' => now(),
                'remember_token' => \Illuminate\Support\Str::random(10),
            ]
        );

        User::firstOrCreate(
            ['email' => 'assistant@school.local'],
            [
                'name' => 'Assistant',
                'password' => Hash::make('assist123'),
                'role' => 'assistant',
                'is_active' => true,
                'email_verified_at' => now(),
                'remember_token' => \Illuminate\Support\Str::random(10),
            ]
        );

        // 2. Import Default Settings
        $this->call([
            SettingsSeeder::class,
        ]);

        // 3. Academic Year
        AcademicYear::firstOrCreate(
            ['name' => (string) date('Y')],
            [
                'start_date' => date('Y') . '-01-05',
                'end_date' => date('Y') . '-12-15',
                'is_current' => true,
                'current_term' => 1,
            ]
        );

        // 4. Week Days
        $dayNames = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday'];
        foreach ($dayNames as $i => $day) {
            WeekDay::firstOrCreate(
                ['day_number' => $i + 1],
                ['name' => $day, 'is_working_day' => true]
            );
        }

        // 5. Time Slots
        $this->createTimeSlots();

        // 6. Grades (1-13)
        $grades = [];
        for ($i = 1; $i <= 13; $i++) {
            $grades[$i] = Grade::firstOrCreate(
                ['level' => $i],
                ['name' => "Grade $i"]
            );
        }

        // 7. Subjects (complete Sri Lankan curriculum)
        $subjects = $this->createSubjects();

        // 8. Classes & Curriculum (grade-subject links with period counts)
        $this->createClassesAndCurriculum($grades, $subjects);

        Log::info('FreshSeeder completed: ' . Subject::count() . ' subjects, ' . SchoolClass::count() . ' classes');
    }

    private function createTimeSlots(): void
    {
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

        try {
            TimeSlotGenerator::generate();
        } catch (\Exception $e) {
            Log::warning('TimeSlot generation failed, using fallback: ' . $e->getMessage());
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
            \App\Models\TimeSlot::create($slot);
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
            'PTS'                   => ['code' => 'PTS',   'color' => '#94a3b8', 'cat' => 'core',     'label' => 'Core Subjects',            'periods' => 3],

            // ===== O/L BASKET SUBJECTS =====
            // BASKET I
            'Geography'             => ['code' => 'GEO',   'color' => '#d8b4fe', 'cat' => 'basket',   'label' => 'කූඩය I / Basket I',       'periods' => 3, 'basket' => 1],
            'Civic Education'       => ['code' => 'CIV',   'color' => '#c4b5fd', 'cat' => 'basket',   'label' => 'කූඩය I / Basket I',       'periods' => 3, 'basket' => 1],
            'Entrepreneurship Studies' => ['code' => 'ENT', 'color' => '#8b5cf6', 'cat' => 'basket',   'label' => 'කූඩය I / Basket I',       'periods' => 3, 'basket' => 1],
            'Business & Accounting Studies' => ['code' => 'BAS', 'color' => '#7c3aed', 'cat' => 'basket', 'label' => 'කූඩය I / Basket I',   'periods' => 3, 'basket' => 1],
            'Sinhala Literature'    => ['code' => 'SINLIT','color' => '#fca5a5', 'cat' => 'basket',   'label' => 'කූඩය I / Basket I',       'periods' => 3, 'basket' => 1],
            'Tamil Literature'      => ['code' => 'TAMLIT','color' => '#a78bfa', 'cat' => 'basket',   'label' => 'කූඩය I / Basket I',       'periods' => 3, 'basket' => 1],

            // BASKET II
            'Eastern Music'         => ['code' => 'MUS-E', 'color' => '#f9a8d4', 'cat' => 'basket',   'label' => 'කූඩය II / Basket II',     'periods' => 3, 'basket' => 2],
            'Western Music'         => ['code' => 'MUS-W', 'color' => '#f472b6', 'cat' => 'basket',   'label' => 'කූඩය II / Basket II',     'periods' => 3, 'basket' => 2],
            'Art'                   => ['code' => 'ART',   'color' => '#fb7185', 'cat' => 'basket',   'label' => 'කූඩය II / Basket II',     'periods' => 3, 'basket' => 2],
            'Dancing'               => ['code' => 'DAN',   'color' => '#e879f9', 'cat' => 'basket',   'label' => 'කූඩය II / Basket II',     'periods' => 3, 'basket' => 2],
            'Drama & Theatre'       => ['code' => 'DRA',   'color' => '#d946ef', 'cat' => 'basket',   'label' => 'කූඩය II / Basket II',     'periods' => 3, 'basket' => 2],

            // BASKET III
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
        }

        return $models;
    }

    private function createClassesAndCurriculum(array $grades, array $subjects): void
    {
        // Primary (1-5): 2 sections
        for ($g = 1; $g <= 5; $g++) {
            $grade = $grades[$g];
            foreach (['A', 'B'] as $section) {
                SchoolClass::firstOrCreate(
                    ['grade_id' => $grade->id, 'name' => "{$g}-{$section}"]
                );
            }
            $this->assignPrimaryCurriculum($grade, $subjects);
        }

        // Secondary (6-11): 3 sections
        for ($g = 6; $g <= 11; $g++) {
            $grade = $grades[$g];
            foreach (['A', 'B', 'C'] as $section) {
                SchoolClass::firstOrCreate(
                    ['grade_id' => $grade->id, 'name' => "{$g}-{$section}"]
                );
            }
            $this->assignOlCurriculum($grade, $subjects, $g);
        }

        // A/L (12-13): 4 stream classes
        foreach ([12, 13] as $g) {
            $grade = $grades[$g];
            foreach (['Science', 'Arts', 'Commerce', 'Technology'] as $stream) {
                SchoolClass::firstOrCreate(
                    ['grade_id' => $grade->id, 'name' => "{$g}-{$stream}"]
                );
            }
            $this->assignAlCurriculum($grade, $subjects, $g);
        }
    }

    private function assignPrimaryCurriculum($grade, array $subjects): void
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
        }
    }

    private function assignOlCurriculum($grade, array $subjects, int $gradeLevel): void
    {
        if ($gradeLevel >= 6 && $gradeLevel <= 9) {
            // Grades 6-9: All subjects mandatory
            $coreSubjects = [
                'Buddhism' => 2, 'Sinhala Language' => 5, 'English Language' => 5,
                'Mathematics' => 5, 'Science' => 5, 'History' => 2,
                'Geography' => 2, 'Civic Education' => 2, 'PTS' => 3,
                'Tamil Language' => 2, 'Health & Physical Education' => 2,
                'Library (Secondary)' => 1,
            ];

            $aestheticSubjects = ['Eastern Music', 'Western Music', 'Art', 'Dancing', 'Drama & Theatre'];

            foreach ($coreSubjects as $subName => $periods) {
                $subject = $subjects[$subName] ?? null;
                if (!$subject) continue;
                $grade->subjects()->syncWithoutDetaching([
                    $subject->id => ['periods_per_week' => $periods, 'is_mandatory' => true]
                ]);
            }

            foreach ($aestheticSubjects as $subName) {
                $subject = $subjects[$subName] ?? null;
                if (!$subject) continue;
                $grade->subjects()->syncWithoutDetaching([
                    $subject->id => ['periods_per_week' => 3, 'is_mandatory' => true]
                ]);
            }
        } else {
            // Grades 10-11: Core + Baskets
            $coreSubjects = [
                'Buddhism' => 2, 'Sinhala Language' => 5, 'English Language' => 5,
                'Mathematics' => 6, 'Science' => ($gradeLevel == 10) ? 6 : 3,
                'History' => 3, 'Library (Secondary)' => 1,
            ];

            $allBasket1 = ['Geography' => 3, 'Civic Education' => 3, 'Tamil Language' => 3, 'Business & Accounting Studies' => 3];
            $allBasket2 = ['Eastern Music' => 3, 'Western Music' => 3, 'Art' => 3, 'Dancing' => 3, 'Drama & Theatre' => 3];
            $allBasket3 = ['ICT' => 3, 'Health & Physical Education' => 3, 'Agriculture & Food Tech' => 3, 'Home Economics' => 3, 'Design & Technology' => 3];

            $allSubjects = array_merge($coreSubjects, $allBasket1, $allBasket2, $allBasket3);
            foreach ($allSubjects as $subName => $periods) {
                $subject = $subjects[$subName] ?? null;
                if (!$subject) continue;
                $grade->subjects()->syncWithoutDetaching([
                    $subject->id => ['periods_per_week' => $periods, 'is_mandatory' => isset($coreSubjects[$subName])]
                ]);
            }
        }
    }

    private function assignAlCurriculum($grade, array $subjects, int $gradeLevel): void
    {
        $streams = [
            'science'  => ['Biology', 'Chemistry', 'Physics'],
            'arts'     => ['Sinhala Literature', 'History', 'Political Science'],
            'commerce' => ['Business Studies', 'Economics', 'Accounting'],
            'tech'     => ['Engineering Technology', 'Science for Technology', 'Biosystems Technology'],
        ];

        // Register all stream subjects + common subjects
        foreach ($streams as $streamSubjects) {
            foreach ($streamSubjects as $subName) {
                $sub = $subjects[$subName] ?? null;
                if (!$sub) continue;
                $grade->subjects()->syncWithoutDetaching([
                    $sub->id => ['periods_per_week' => 10]
                ]);
            }
        }

        // General English (all streams)
        $genEng = $subjects['General English'] ?? null;
        if ($genEng) {
            $grade->subjects()->syncWithoutDetaching([
                $genEng->id => ['periods_per_week' => 6]
            ]);
        }

        // GIT for Grade 12
        if ($gradeLevel == 12) {
            $git = $subjects['General Info. Tech'] ?? null;
            if ($git) {
                $grade->subjects()->syncWithoutDetaching([
                    $git->id => ['periods_per_week' => 2]
                ]);
            }
        }
    }
}
