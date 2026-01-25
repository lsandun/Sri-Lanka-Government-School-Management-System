<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\WeekDay;
use App\Models\TimeSlot;
use Carbon\Carbon;

class TimetableSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // 1. Seed WeekDays
        $days = [
            ['name' => 'Monday', 'day_number' => 1],
            ['name' => 'Tuesday', 'day_number' => 2],
            ['name' => 'Wednesday', 'day_number' => 3],
            ['name' => 'Thursday', 'day_number' => 4],
            ['name' => 'Friday', 'day_number' => 5],
        ];

        foreach ($days as $day) {
            WeekDay::updateOrCreate(
                ['day_number' => $day['day_number']], 
                ['name' => $day['name'], 'is_working_day' => true]
            );
        }

        // 2. Seed TimeSlots (Sri Lankan Standard: 8 Periods + Interval)
        $slots = [
            ['slot_number' => 1, 'start' => '07:30', 'end' => '08:10', 'is_break' => false, 'label' => 'Period 1'],
            ['slot_number' => 2, 'start' => '08:10', 'end' => '08:50', 'is_break' => false, 'label' => 'Period 2'],
            ['slot_number' => 3, 'start' => '08:50', 'end' => '09:30', 'is_break' => false, 'label' => 'Period 3'],
            ['slot_number' => 4, 'start' => '09:30', 'end' => '10:10', 'is_break' => false, 'label' => 'Period 4'],
            
            // Interval
            ['slot_number' => 99, 'start' => '10:10', 'end' => '10:30', 'is_break' => true, 'label' => 'Interval'],
            
            ['slot_number' => 5, 'start' => '10:30', 'end' => '11:10', 'is_break' => false, 'label' => 'Period 5'],
            ['slot_number' => 6, 'start' => '11:10', 'end' => '11:50', 'is_break' => false, 'label' => 'Period 6'],
            ['slot_number' => 7, 'start' => '11:50', 'end' => '12:30', 'is_break' => false, 'label' => 'Period 7'],
            ['slot_number' => 8, 'start' => '12:30', 'end' => '13:10', 'is_break' => false, 'label' => 'Period 8'],
        ];

        foreach ($slots as $slot) {
            TimeSlot::updateOrCreate(
                ['slot_number' => $slot['slot_number']],
                [
                    'start_time' => Carbon::createFromTimeString($slot['start'])->format('H:i:s'),
                    'end_time' => Carbon::createFromTimeString($slot['end'])->format('H:i:s'),
                    'is_break' => $slot['is_break'],
                    'label' => $slot['label']
                ]
            );
        }
    }
}
