<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Subject;

class SriLankaCurriculumSeeder extends Seeder
{
    /**
     * Run the database seeds.
     * This seeder aligns subject colors and (simulated) period requirements 
     * with the Sri Lankan curriculum standards.
     * 
     * Logic implemented in Frontend (TimetableBuilder.vue):
     * - Maths/Languages: 5 Periods
     * - Group Subjects: 2 Periods
     * - Aesthetics: 3 Periods
     */
    public function run(): void
    {
        $subjects = Subject::all();

        foreach ($subjects as $subject) {
            $name = strtolower($subject->name);
            $color = $subject->color; // Keep existing if set, or update? Let's update for consistency.

            // Color Coding Standard
            if (str_contains($name, 'math')) {
                $color = 'border-blue-500 bg-blue-50';
            } elseif (str_contains($name, 'science')) {
                $color = 'border-purple-500 bg-purple-50';
            } elseif (str_contains($name, 'english') || str_contains($name, 'sinhala') || str_contains($name, 'tamil')) {
                $color = 'border-green-500 bg-green-50';
            } elseif (str_contains($name, 'history') || str_contains($name, 'religion') || str_contains($name, 'buddhism')) {
                $color = 'border-orange-500 bg-orange-50';
            } elseif (str_contains($name, 'aesthetic') || str_contains($name, 'art') || str_contains($name, 'music') || str_contains($name, 'dance')) {
                $color = 'border-pink-500 bg-pink-50';
            } elseif (str_contains($name, 'health') || str_contains($name, 'pts')) {
                $color = 'border-teal-500 bg-teal-50';
            }

            if ($color !== $subject->color) {
                $subject->update(['color' => $color]);
            }
        }
        
        $this->command->info('Sri Lankan Curriculum Standards applied to Subject Colors.');
    }
}
