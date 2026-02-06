<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class FreshSeeder extends Seeder
{
    /**
     * Seed the application's database for a FRESH start (no demo data).
     */
    public function run(): void
    {
        // 1. Create Default Users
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

        // 2. Import Default Settings
        $this->call([
            SettingsSeeder::class,
        ]);
        
        // Note: We intentionally DO NOT call RealSchoolSeeder or TimetableSeeder here.
    }
}
