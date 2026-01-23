<?php

namespace Database\Seeders;

use App\Models\Setting;
use Illuminate\Database\Seeder;

class SettingsSeeder extends Seeder
{
    public function run(): void
    {
        $settings = [
            ['key' => 'school_name', 'value' => 'AM/Rajagalathenna Maha Vidyalaya'],
            ['key' => 'school_address', 'value' => 'Rajagalathenna, Ampara'],
            ['key' => 'school_logo', 'value' => null], // Path to logo
            ['key' => 'school_phone', 'value' => '063-222XXXX'],
        ];

        foreach ($settings as $setting) {
            Setting::updateOrCreate(
                ['key' => $setting['key']],
                ['value' => $setting['value']]
            );
        }
    }
}
