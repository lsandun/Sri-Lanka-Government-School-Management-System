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
use Carbon\Carbon;
use Illuminate\Support\Str;

class RealSchoolSeeder extends Seeder
{
    public function run(): void
    {
        try {
            // 1. Cleanup (Order matters!)
            // \Illuminate\Support\Facades\Schema::disableForeignKeyConstraints();
            
            DB::table('timetable_entries')->delete();
            DB::table('class_subject_teachers')->delete();
            DB::table('allocations')->delete();
            DB::table('classes')->delete();
            DB::table('grade_subject')->delete();
            DB::table('teacher_subject')->delete();
            DB::table('grades')->delete();
            DB::table('teachers')->delete();
            DB::table('subjects')->delete();
            
            // \Illuminate\Support\Facades\Schema::enableForeignKeyConstraints();

            echo "Grades remaining: " . DB::table('grades')->count() . PHP_EOL;

            // 2. Create Grades (6-13)
            $grades = [];
            for ($i = 6; $i <= 13; $i++) {
                echo "Creating Grade $i..." . PHP_EOL;
                $grades[$i] = Grade::firstOrCreate(
                    ['level' => $i],
                    ['name' => "Grade $i"]
                );
            }

            // 3. Create Subjects
            $subjects = $this->createSubjects();

            // 4. Create Teachers
            $teachers = $this->createTeachers($subjects);

            // 5. Structure & Curriculum & Allocations
            // Loop Grades 6-11 (O/L)
            for ($g = 6; $g <= 11; $g++) {
                $grade = $grades[$g];
                
                // Create Classes A, B, C
                $classes = [];
                foreach (['A', 'B', 'C'] as $name) {
                    $classes[] = SchoolClass::firstOrCreate(
                        ['grade_id' => $grade->id, 'name' => "{$grade->level}-{$name}"]
                    );
                }

                // Attach Curriculum & Assign Teachers
                echo "Assigning Curriculum for {$grade->name}..." . PHP_EOL;
                $this->assignOlCurriculum($grade, $classes, $subjects, $teachers);
            }

            // Loop Grades 12-13 (A/L) - Simplified for now
            foreach ([12, 13] as $g) {
                $grade = $grades[$g];
                echo "Processing A/L Grade $g..." . PHP_EOL;
                // Science Class
                $scienceClass = SchoolClass::firstOrCreate(
                    ['grade_id' => $grade->id, 'name' => "{$g}-Science-A"]
                );
                // Arts Class
                $artsClass = SchoolClass::firstOrCreate(
                    ['grade_id' => $grade->id, 'name' => "{$g}-Arts-A"]
                );
                
                $this->assignAlCurriculum($grade, $scienceClass, $artsClass, $subjects, $teachers);
            }
        } catch (\Exception $e) {
            dd($e->getMessage());
        }
    }

    private function createSubjects()
    {
        $list = [
            // Core (6-11)
            'Buddhism' => ['code' => 'REL', 'color' => '#fcd34d', 'periods' => 2],
            'Catholicism' => ['code' => 'RC', 'color' => '#fcd34d', 'periods' => 2], 
            'Islam' => ['code' => 'ISL', 'color' => '#fcd34d', 'periods' => 2],
            'Sinhala Language' => ['code' => 'SIN', 'color' => '#fca5a5', 'periods' => 5],
            'Mathematics' => ['code' => 'MATH', 'color' => '#93c5fd', 'periods' => 5],
            'Science' => ['code' => 'SCI', 'color' => '#86efac', 'periods' => 5],
            'English Language' => ['code' => 'ENG', 'color' => '#cbd5e1', 'periods' => 5],
            'History' => ['code' => 'HIS', 'color' => '#fdba74', 'periods' => 2],
            
            // Bucket 1 (Social)
            'Geography' => ['code' => 'GEO', 'color' => '#d8b4fe', 'periods' => 2],
            'Civics' => ['code' => 'CIV', 'color' => '#d8b4fe', 'periods' => 2],
            'Tamil' => ['code' => 'TAM', 'color' => '#d8b4fe', 'periods' => 2],

            // Bucket 2 (Aesthetic)
            'Eastern Music' => ['code' => 'MUS-E', 'color' => '#f9a8d4', 'periods' => 3],
            'Western Music' => ['code' => 'MUS-W', 'color' => '#f9a8d4', 'periods' => 3],
            'Art' => ['code' => 'ART', 'color' => '#f9a8d4', 'periods' => 3],
            'Dancing' => ['code' => 'DAN', 'color' => '#f9a8d4', 'periods' => 3],

            // Bucket 3 (Technical)
            'ICT' => ['code' => 'ICT', 'color' => '#a5f3fc', 'periods' => 2],
            'Health & PE' => ['code' => 'HPE', 'color' => '#bef264', 'periods' => 2],
            
            // A/L
            'Biology' => ['code' => 'BIO', 'color' => '#86efac', 'periods' => 8],
            'Physics' => ['code' => 'PHY', 'color' => '#86efac', 'periods' => 8],
            'Chemistry' => ['code' => 'CHEM', 'color' => '#86efac', 'periods' => 8],
            'Combined Maths' => ['code' => 'CMATH', 'color' => '#93c5fd', 'periods' => 8],
            'Economics' => ['code' => 'ECON', 'color' => '#fca5a5', 'periods' => 8],
            'Business Studies' => ['code' => 'BS', 'color' => '#fca5a5', 'periods' => 8],
        ];

        $models = [];
        foreach ($list as $name => $data) {
            $models[$name] = Subject::firstOrCreate(
                ['name' => $name],
                [
                    'code' => $data['code'],
                    'color' => $data['color']
                ]
            );
            // Store periods config for later use ideally, but we pass it manually in loops
        }
        return $models;
    }

    private function createTeachers($subjects)
    {
        $staff = [
            // Format: [Name, [Subjects]]
            ['Ven. S. Thero', ['Buddhism', 'Sinhala Language', 'History']],
            ['Mr. A. Perera', ['Mathematics', 'Combined Maths']],
            ['Mrs. K. Silva', ['Mathematics', 'Science']],
            ['Mrs. C. Jayasuriya', ['Sinhala Language', 'History']],
            ['Mr. M. Fernando', ['Sinhala Language', 'Geography']],
            ['Dr. A. Weerasinghe', ['Science', 'Biology', 'Chemistry']],
            ['Mr. T. Bandara', ['Science', 'Physics']],
            ['Ms. F. Azwer', ['English Language', 'General English']],
            ['Mr. David Colin', ['English Language', 'General English']],
            ['Mrs. P. Gamage', ['Health & PE', 'Science']],
            ['Mr. D. Wickramasinghe', ['ICT', 'Mathematics']],
            ['Mrs. R. Kumari', ['History', 'Civics']],
            ['Mr. S. Raj', ['Tamil', 'Hinduism']], // If needed
            ['Mrs. N. Perera', ['Eastern Music', 'Western Music']],
            ['Mr. K. Dias', ['Art', 'Dancing']],
            ['Ms. L. De Silva', ['Civics', 'Geography', 'History']],
            ['Mr. J. Peiris', ['Catholicism', 'English Language']],
        ];

        // Fill remaining generic teachers to reach ~30
        for ($i=1; $i<=15; $i++) {
            $staff[] = ["Teacher $i", array_rand($subjects, 2)];
        }

        $teacherModels = [];
        foreach ($staff as $idx => $data) {
            $name = $data[0];
            $tSubjects = $data[1]; // Array of names

            // Create Teacher
            $teacher = Teacher::firstOrCreate(
                ['full_name' => $name],
                [
                    'email' => strtolower(str_replace(' ', '.', $name)) . '@school.local',
                    'subject' => $tSubjects, // JSON field
                    'employee_id' => 'EMP-' . str_pad($idx + 1, 4, '0', STR_PAD_LEFT),
                    'nic' => rand(70, 99) . rand(1000000, 9999999) . 'V',
                    'gender' => str_starts_with($name, 'Mr.') || str_starts_with($name, 'Ven.') ? 'Male' : 'Female',
                    'designation' => str_starts_with($name, 'Ven.') ? 'Religious Instructor' : 'Teacher',
                    'phone' => '07' . rand(10000000, 99999999),
                    'appointment_date' => Carbon::now()->subYears(rand(1, 20))->format('Y-m-d'),
                ]
            );

            // Sync Pivot
            $subjectIds = [];
            foreach ($tSubjects as $sName) {
                if (isset($subjects[$sName])) {
                    $subjectIds[] = $subjects[$sName]->id;
                }
            }
            $teacher->subjects()->sync($subjectIds);
            
            // Store for easy lookup
            // Key by Name and Subjects for smart matching
            $teacherModels[] = ['model' => $teacher, 'subjects' => $tSubjects];
        }

        return $teacherModels;
    }

    private function assignOlCurriculum($grade, $classes, $subjects, $teachers)
    {
        // Define Curriculum
        $curriculum = [
            'Buddhism' => 2,
            'Sinhala Language' => 5,
            'Mathematics' => 5,
            'Science' => 5,
            'English Language' => 5,
            'History' => 2,
            'Geography' => 2, // Bucket 1 Choice
            'ICT' => 2,       // Bucket 3 Choice
            'Health & PE' => 2 // Bucket 3 Choice
        ];

        // Attach to Grade & Classes
        foreach ($curriculum as $subName => $periods) {
            $subject = $subjects[$subName] ?? null;
            if (!$subject) continue;

            // 1. Attach to Grade Pivot
            $grade->subjects()->syncWithoutDetaching([$subject->id => ['periods_per_week' => $periods, 'is_mandatory' => true]]);

            // 2. Assign to Classes (Allocation)
            foreach ($classes as $cls) {
                
                // FIND TEACHER (Constraint Logic)
                // Specific assignments for contention
                $teacher = null;

                if ($subName === 'Mathematics') {
                    if (in_array($grade->level, [6, 7]) && in_array($cls->name, ['A', 'B'])) {
                         $teacher = $this->findTeacherByName('Mr. A. Perera', $teachers);
                    } elseif (in_array($grade->level, [6, 7]) && $cls->name === 'C') {
                         $teacher = $this->findTeacherByName('Mrs. K. Silva', $teachers);
                    }
                }
                
                if ($subName === 'Buddhism' && $grade->level == 6) {
                    $teacher = $this->findTeacherByName('Ven. S. Thero', $teachers);
                }

                // Default: Find any qualified teacher
                if (!$teacher) {
                    $teacher = $this->findQualifiedTeacher($subName, $teachers);
                }

                if ($teacher) {
                    $this->createAllocation($cls, $subject, $teacher['model'], $grade);
                }
            }
        }
    }

    private function assignAlCurriculum($grade, $sciClass, $artsClass, $subjects, $teachers)
    {
        // Science Stream
        $sciSubs = ['Biology' => 8, 'Chemistry' => 8, 'Physics' => 8, 'English Language' => 5];
        foreach ($sciSubs as $subName => $periods) {
            if (!isset($subjects[$subName])) continue;
            $sub = $subjects[$subName];
            $grade->subjects()->syncWithoutDetaching([$sub->id => ['periods_per_week' => $periods]]);
            
            $teacher = $this->findQualifiedTeacher($subName, $teachers);
            if ($teacher) $this->createAllocation($sciClass, $sub, $teacher['model'], $grade);
        }

        // Arts Stream
        $artsSubs = ['Sinhala Language' => 8, 'History' => 8, 'Geography' => 8, 'English Language' => 5];
        foreach ($artsSubs as $subName => $periods) {
             if (!isset($subjects[$subName])) continue;
             $sub = $subjects[$subName];
             $grade->subjects()->syncWithoutDetaching([$sub->id => ['periods_per_week' => $periods]]);

             $teacher = $this->findQualifiedTeacher($subName, $teachers);
             if ($teacher) $this->createAllocation($artsClass, $sub, $teacher['model'], $grade);
        }
    }

    private function findTeacherByName($name, $teachersList)
    {
        foreach ($teachersList as $t) {
            if ($t['model']->full_name === $name) return $t;
        }
        return null;
    }

    private function findQualifiedTeacher($subjectName, $teachersList)
    {
        // Shuffle for randomness
        $shuffled = $teachersList;
        shuffle($shuffled);
        foreach ($shuffled as $t) {
            if (in_array($subjectName, $t['subjects'])) { // Simple array check from our local list
                return $t;
            }
        }
        return null;
    }

    private function createAllocation($class, $subject, $teacherModel, $grade)
    {
        // 1. Primary System Allocation
        ClassSubjectTeacher::updateOrCreate(
            [
                'class_id' => $class->id,
                'subject_id' => $subject->id
            ],
            [
                'teacher_id' => $teacherModel->id
            ]
        );

        // 2. Legacy Allocation Mirror (For Dropdowns)
        Allocation::updateOrCreate(
            [
                'grade' => (string)$grade->level,
                'class_name' => $class->name,
                'subject_name' => $subject->name
            ],
            [
                'teacher_id' => $teacherModel->id
            ]
        );
    }
}
