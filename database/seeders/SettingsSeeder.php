<?php

namespace Database\Seeders;

use App\Models\Setting;
use Illuminate\Database\Seeder;

class SettingsSeeder extends Seeder
{
    public function run(): void
    {
        $settings = [
            ['key' => 'school_name', 'value' => 'AM/Rajagalathanna Maha Vidyalaya'],
            ['key' => 'school_address', 'value' => 'Rajagalathanna, Padiyathalawa, Ampara District, Eastern Province, Sri Lanka'],
            ['key' => 'school_logo', 'value' => null],
            ['key' => 'school_phone', 'value' => '063-2270XXX'],
            ['key' => 'school_timing_config', 'value' => json_encode([
                'same_time_all_week' => true,
                'global' => ['start' => '07:30', 'end' => '13:30'],
                'days' => [
                    'Monday' => ['start' => '07:30', 'end' => '13:30', 'active' => true],
                    'Tuesday' => ['start' => '07:30', 'end' => '13:30', 'active' => true],
                    'Wednesday' => ['start' => '07:30', 'end' => '13:30', 'active' => true],
                    'Thursday' => ['start' => '07:30', 'end' => '13:30', 'active' => true],
                    'Friday' => ['start' => '07:30', 'end' => '11:30', 'active' => true], // Typical for Muslim schools or early Friday
                ]
            ])],
            ['key' => 'period_structure_config', 'value' => json_encode([
                'duration_minutes' => 40,
                'assembly_minutes' => 0,
                'breaks' => [
                    ['name' => 'Interval', 'start' => '10:10', 'end' => '10:30']
                ]
            ])],
        ];

        foreach ($settings as $setting) {
            Setting::updateOrCreate(
                ['key' => $setting['key']],
                ['value' => $setting['value']]
            );
        }
    }
}
