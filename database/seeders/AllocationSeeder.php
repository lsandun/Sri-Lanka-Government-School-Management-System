<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Allocation;
use App\Models\Teacher;
use Illuminate\Support\Facades\DB;

class AllocationSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // 1. Clear existing allocations for test classes
        Allocation::whereIn('class_name', ['A'])->whereIn('grade', ['6', '10'])->delete();

        $classes = [
            ['grade' => '6', 'class' => 'A'],
            ['grade' => '10', 'class' => 'A'],
        ];

        $coreSubjects = [
            'Mathematics', 
            'Science', 
            'English', 
            'Sinhala', 
            'History', 
            'Religion'
        ];

        foreach ($classes as $cls) {
            foreach ($coreSubjects as $subject) {
                // Find a teacher who teaches this subject
                // Note: 'subject' column is JSON, so we use LIKE for simple searching
                // Ideally this would be exact JSON searching but LIKE is sufficient for seeding
                $teacher = Teacher::where('subject', 'LIKE', '%' . $subject . '%')
                                ->inRandomOrder()
                                ->first();

                if ($teacher) {
                    Allocation::create([
                        'grade' => $cls['grade'],
                        'class_name' => $cls['class'],
                        'subject_name' => $subject,
                        'teacher_id' => $teacher->id,
                    ]);
                }
            }
            
            // Add a few extra random ones
            Allocation::create([
                'grade' => $cls['grade'],
                'class_name' => $cls['class'],
                'subject_name' => 'Information Technology',
                'teacher_id' => Teacher::where('subject', 'LIKE', '%Information Technology%')->inRandomOrder()->first()?->id
            ]);
        }
    }
}
