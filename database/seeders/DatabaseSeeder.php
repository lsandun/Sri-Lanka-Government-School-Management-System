<?php

namespace Database\Seeders;

use App\Models\User;
// use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        User::factory()->create([
            'name' => 'Principal',
            'email' => 'admin@school.local',
            'password' => Hash::make('admin123'),
            'role' => 'admin',
            'is_active' => true,
        ]);

        User::factory()->create([
            'name' => 'Assistant',
            'email' => 'assistant@school.local',
            'password' => Hash::make('assist123'),
            'role' => 'assistant',
            'is_active' => true,
        ]);

        $this->call([
            SettingsSeeder::class,
            // TeacherSeeder::class, // Replaced by RealSchoolSeeder
            // AllocationSeeder::class, // Replaced by RealSchoolSeeder
            RealSchoolSeeder::class,
            TimetableSeeder::class,
        ]);
    }
}
