<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Grade;
use App\Models\Subject;
use App\Models\SchoolClass;
use App\Models\Teacher;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class SmartMatrixSeeder extends Seeder
{
    public function run(): void
    {
        // 1. TRUNCATE ALL RELEVANT TABLES
        Schema::disableForeignKeyConstraints();
        DB::table('class_subject_teachers')->truncate();
        DB::table('teacher_subject')->truncate();
        DB::table('grade_subject')->truncate();
        SchoolClass::truncate();
        Grade::truncate();
        Subject::truncate();
        Teacher::truncate(); // We are creating fresh teachers too
        Schema::enableForeignKeyConstraints();

        $this->command->info('Tables truncated. Seeding SMART data...');

        // ----------------------------------------------------
        // 1. CREATE SUBJECTS
        // ----------------------------------------------------
        $subjects = [
            // Maths Unit
            ['name' => 'Mathematics', 'code' => 'MATH', 'color' => '#bbf7d0'],
            ['name' => 'Physics', 'code' => 'PHY', 'color' => '#93c5fd'],
            ['name' => 'Chemistry', 'code' => 'CHEM', 'color' => '#d8b4fe'],
            ['name' => 'Combined Maths', 'code' => 'CMATH', 'color' => '#ef4444'],
            
            // Language Unit
            ['name' => 'Sinhala', 'code' => 'SIN', 'color' => '#bfdbfe'],
            ['name' => 'English', 'code' => 'ENG', 'color' => '#fed7aa'],
            ['name' => 'Tamil', 'code' => 'TAM', 'color' => '#fbcfe8'],
            ['name' => 'French', 'code' => 'FR', 'color' => '#ddd6fe'],
            ['name' => 'General English', 'code' => 'GEN', 'color' => '#fed7aa'],

            // Aesthetic Unit
            ['name' => 'Music', 'code' => 'MUS', 'color' => '#fde68a'],
            ['name' => 'Art', 'code' => 'ART', 'color' => '#fde68a'],
            ['name' => 'Dancing', 'code' => 'DNC', 'color' => '#fde68a'],

            // Religion Unit
            ['name' => 'Buddhism', 'code' => 'REL', 'color' => '#fef3c7'],

            // Science Unit
            ['name' => 'Science', 'code' => 'SCI', 'color' => '#ddd6fe'],
            ['name' => 'Health', 'code' => 'HLTH', 'color' => '#fecaca'],
            ['name' => 'Biology', 'code' => 'BIO', 'color' => '#86efac'],

            // Social Unit
            ['name' => 'History', 'code' => 'HIST', 'color' => '#e5e7eb'],
            ['name' => 'Geography', 'code' => 'GEO', 'color' => '#bae6fd'],
            ['name' => 'Civics', 'code' => 'CIV', 'color' => '#fbcfe8'],

            // Tech Unit
            ['name' => 'ICT', 'code' => 'ICT', 'color' => '#c7d2fe'],
            ['name' => 'PTS', 'code' => 'PTS', 'color' => '#e9d5ff'],
            
            // Primary
            ['name' => 'Environment', 'code' => 'ENV', 'color' => '#a7f3d0'],
        ];

        foreach ($subjects as $sub) {
            Subject::create($sub);
        }

        // ----------------------------------------------------
        // 2. CREATE GRADES (1-13)
        // ----------------------------------------------------
        // Primary (1-5)
        for ($i = 1; $i <= 5; $i++) {
            $grade = Grade::create(['name' => (string)$i, 'level' => $i]);
            foreach (['A', 'B'] as $cls) SchoolClass::create(['name' => "$i-$cls", 'grade_id' => $grade->id]);
            $this->attachSubjectsToGrade($grade, ['Buddhism', 'Sinhala', 'Mathematics', 'Environment', 'English']);
        }
        // Junior (6-11)
        for ($i = 6; $i <= 11; $i++) {
            $grade = Grade::create(['name' => (string)$i, 'level' => $i]);
            foreach (['A', 'B', 'C'] as $cls) SchoolClass::create(['name' => "$i-$cls", 'grade_id' => $grade->id]);
            $this->attachSubjectsToGrade($grade, ['Buddhism', 'Sinhala', 'Mathematics', 'Science', 'History', 'English', 'Geography', 'Civics', 'ICT', 'Health']);
        }
        // AL (12-13)
        foreach ([12, 13] as $lvl) {
            $grade = Grade::create(['name' => (string)$lvl, 'level' => $lvl]);
            SchoolClass::create(['name' => "$lvl-Maths", 'grade_id' => $grade->id]);
            SchoolClass::create(['name' => "$lvl-Bio", 'grade_id' => $grade->id]);
            $this->attachSubjectsToGrade($grade, ['Combined Maths', 'Physics', 'Chemistry', 'Biology', 'General English', 'Buddhism']);
        }

        // ----------------------------------------------------
        // 3. CREATE SMART TEACHERS
        // ----------------------------------------------------
        
        // Factory Helper
        $createTeacher = function($name, $subjects) {
            $t = Teacher::factory()->create(['full_name' => $name, 'status' => 'Active']);
            $subIds = Subject::whereIn('name', $subjects)->pluck('id');
            foreach ($subIds as $id) {
                DB::table('teacher_subject')->insert([
                    'teacher_id' => $t->id,
                    'subject_id' => $id,
                    'is_primary' => true,
                    'created_at' => now(), 'updated_at' => now()
                ]);
            }
        };

        // Maths Unit (5 Teachers)
        $createTeacher('Mr. S. Perera (Maths Head)', ['Mathematics', 'Combined Maths', 'Physics']);
        $createTeacher('Mrs. K. Silva', ['Mathematics']);
        $createTeacher('Mr. Nuwan Pradeep', ['Mathematics', 'Physics']);
        $createTeacher('Ms. Amalini Gunawardena', ['Combined Maths']);
        $createTeacher('Mr. T. Bandara', ['Chemistry', 'Science']);

        // Language Unit (5 Teachers)
        $createTeacher('Mrs. C. Jayasuriya (Lang Head)', ['Sinhala', 'History']);
        $createTeacher('Mr. David Colin', ['English', 'General English']);
        $createTeacher('Ms. F. Azwer', ['Tamil', 'English']);
        $createTeacher('Mrs. R. Pieris', ['French', 'English']);
        $createTeacher('Mrs. S. Dissanayake', ['Sinhala']);

        // Science Unit (4 Teachers)
        $createTeacher('Dr. A. Weerasinghe', ['Biology', 'Science']);
        $createTeacher('Mrs. P. Gamage', ['Science', 'Health']);
        $createTeacher('Mr. K. Sirisena', ['Science', 'Agriculture', 'Environment']);
        $createTeacher('Ms. H. Kumari', ['Science']);

        // Religion & Aesthetics (5 Teachers)
        $createTeacher('Ven. S. Thero', ['Buddhism']);
        $createTeacher('Mr. M. Fernando', ['Buddhism', 'Sinhala']);
        $createTeacher('Mrs. L. De Silva', ['Music']);
        $createTeacher('Mr. J. Peiris', ['Art']);
        $createTeacher('Ms. K. Nethmi', ['Dancing']);
        
        // Tech & Social (5 Teachers)
        $createTeacher('Mr. I. Ratnayake', ['ICT', 'Mathematics']);
        $createTeacher('Mrs. G. Senanayake', ['Geography', 'History']);
        $createTeacher('Mr. P. Ekanayake', ['Civics', 'History']);
        $createTeacher('Ms. T. Samarakoon', ['Health', 'PTS']);
        $createTeacher('Mr. D. Wickramasinghe', ['ICT']);

        $this->command->info('Smart Seeding Completed!');
    }

    private function attachSubjectsToGrade($grade, $subjectNames)
    {
        $subjects = Subject::whereIn('name', $subjectNames)->get();
        foreach ($subjects as $sub) {
            DB::table('grade_subject')->insertOrIgnore([
                'grade_id' => $grade->id,
                'subject_id' => $sub->id,
                'periods_per_week' => 5,
                'is_mandatory' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }
}
