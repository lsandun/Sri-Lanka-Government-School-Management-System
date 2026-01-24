<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Grade;
use App\Models\Subject;
use App\Models\SchoolClass;
use App\Models\Teacher;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class MatrixSeeder extends Seeder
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
        Schema::enableForeignKeyConstraints();

        $this->command->info('Tables truncated. seeding fresh data...');

        // ----------------------------------------------------
        // SUBJECTS
        // ----------------------------------------------------
        $subjects = [
            // Primary & Ordinary Level
            ['name' => 'Buddhism', 'code' => 'REL', 'color' => '#fef3c7'], // Yellow
            ['name' => 'Sinhala', 'code' => 'SIN', 'color' => '#bfdbfe'], // Blue
            ['name' => 'Mathematics', 'code' => 'MATH', 'color' => '#bbf7d0'], // Green
            ['name' => 'Science', 'code' => 'SCI', 'color' => '#ddd6fe'], // Purple
            ['name' => 'English', 'code' => 'ENG', 'color' => '#fed7aa'], // Orange
            ['name' => 'History', 'code' => 'HIST', 'color' => '#e5e7eb'], // Gray
            ['name' => 'Environment', 'code' => 'ENV', 'color' => '#a7f3d0'], // Primary
            ['name' => 'Geography', 'code' => 'GEO', 'color' => '#bae6fd'],
            ['name' => 'Civics', 'code' => 'CIV', 'color' => '#fbcfe8'],
            ['name' => 'Health', 'code' => 'HLTH', 'color' => '#fecaca'],
            ['name' => 'ICT', 'code' => 'ICT', 'color' => '#c7d2fe'],
            ['name' => 'PTS', 'code' => 'PTS', 'color' => '#e9d5ff'],
            ['name' => 'Aesthetic', 'code' => 'EST', 'color' => '#fde68a'], 
            // Advanced Level - Bio
            ['name' => 'Biology', 'code' => 'BIO', 'color' => '#86efac'],
            ['name' => 'Physics', 'code' => 'PHY', 'color' => '#93c5fd'],
            ['name' => 'Chemistry', 'code' => 'CHEM', 'color' => '#d8b4fe'],
            // Advanced Level - Maths
            ['name' => 'Combined Maths', 'code' => 'CMATH', 'color' => '#ef4444'],
            // Advanced Level - Commerce
            ['name' => 'Economics', 'code' => 'ECON', 'color' => '#fbbf24'],
            ['name' => 'Business Studies', 'code' => 'BS', 'color' => '#60a5fa'],
            ['name' => 'Accounting', 'code' => 'ACC', 'color' => '#34d399'],
            // Advanced Level - Arts
            ['name' => 'Logic', 'code' => 'LOG', 'color' => '#f472b6'],
            // Common A/L
            ['name' => 'General English', 'code' => 'GEN_ENG', 'color' => '#fed7aa'],
            ['name' => 'GIT', 'code' => 'GIT', 'color' => '#c7d2fe'],
        ];

        foreach ($subjects as $sub) {
            Subject::create($sub);
        }

        // ----------------------------------------------------
        // GRADES & CLASSES
        // ----------------------------------------------------
        
        // Primary (1-5)
        for ($i = 1; $i <= 5; $i++) {
            // Updated: Just store the number "1", "2"
            $grade = Grade::create(['name' => (string)$i, 'level' => $i]);
            
            // Classes A, B
            foreach (['A', 'B'] as $cls) {
                SchoolClass::create(['name' => "$i-$cls", 'grade_id' => $grade->id]);
            }

            // Attach Subjects
            $this->attachSubjectsToGrade($grade, ['Buddhism', 'Sinhala', 'Mathematics', 'Environment', 'English']);
        }

        // Junior/Ord (6-11)
        for ($i = 6; $i <= 11; $i++) {
            $grade = Grade::create(['name' => (string)$i, 'level' => $i]);

            // Classes A, B, C
            foreach (['A', 'B', 'C'] as $cls) {
                SchoolClass::create(['name' => "$i-$cls", 'grade_id' => $grade->id]);
            }

            // Attach Subjects
            $this->attachSubjectsToGrade($grade, [
                'Buddhism', 'Sinhala', 'Mathematics', 'Science', 'History', 'English', 
                'Geography', 'Civics', 'Health', 'ICT', 'PTS', 'Aesthetic'
            ]);
        }

        // Advanced Level (12-13)
        foreach ([12, 13] as $lvl) {
            $grade = Grade::create(['name' => (string)$lvl, 'level' => $lvl]);

            // Bio Stream Class
            SchoolClass::create(['name' => "$lvl-Bio", 'grade_id' => $grade->id]);
            // Maths Stream Class
            SchoolClass::create(['name' => "$lvl-Maths", 'grade_id' => $grade->id]);
            // Commerce Stream Class
            SchoolClass::create(['name' => "$lvl-Com", 'grade_id' => $grade->id]);
            // Arts Stream Class
            SchoolClass::create(['name' => "$lvl-Arts", 'grade_id' => $grade->id]);

            $alSubjects = [
                'Biology', 'Physics', 'Chemistry', 'Combined Maths', 
                'Economics', 'Business Studies', 'Accounting', 
                'Sinhala', 'Geography', 'Logic', 'General English', 'GIT', 'Buddhism', 'ICT'
            ];
            $this->attachSubjectsToGrade($grade, $alSubjects);
        }

        // ----------------------------------------------------
        // TEACHER QUALIFICATIONS (Guaranteed Distribution)
        // ----------------------------------------------------
        $teachers = Teacher::all();
        $allSubjects = Subject::all();

        if ($teachers->count() > 0 && $allSubjects->count() > 0) {
            
            // 1. Ensure EVERY subject has at least 8 teachers
            foreach ($allSubjects as $subject) {
                // Pick 8 random teachers (or all if less than 8)
                $randomTeachers = $teachers->random(min(8, $teachers->count()));
                foreach ($randomTeachers as $teacher) {
                     DB::table('teacher_subject')->updateOrInsert([
                        'teacher_id' => $teacher->id,
                        'subject_id' => $subject->id
                     ], [
                        'is_primary' => true,
                        'created_at' => now(),
                        'updated_at' => now(),
                     ]);
                }
            }

            // 2. Assign extra random qualifications to enrich data
            foreach ($teachers as $teacher) {
                // Assign 1-2 random additional subjects
                $randomSubjects = $allSubjects->random(rand(1, 2));
                foreach ($randomSubjects as $sub) {
                    DB::table('teacher_subject')->updateOrInsert([
                        'teacher_id' => $teacher->id,
                        'subject_id' => $sub->id
                     ], [
                        'is_primary' => false,
                        'created_at' => now(),
                        'updated_at' => now(),
                     ]);
                }
            }
        }
    }

    private function attachSubjectsToGrade($grade, $subjectNames)
    {
        $subjects = Subject::whereIn('name', $subjectNames)->get();
        foreach ($subjects as $sub) {
            DB::table('grade_subject')->insert([
                'grade_id' => $grade->id,
                'subject_id' => $sub->id,
                'periods_per_week' => 5, // default
                'is_mandatory' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }
}
