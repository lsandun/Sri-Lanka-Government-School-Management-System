<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // 1. Clear existing data
        DB::table('time_slots')->truncate();

        // 2. Insert Correct Slots
        $slots = [
            ['slot_number' => 1, 'start_time' => '07:30:00', 'end_time' => '08:10:00', 'is_break' => false, 'label' => 'Period 1'],
            ['slot_number' => 2, 'start_time' => '08:10:00', 'end_time' => '08:50:00', 'is_break' => false, 'label' => 'Period 2'],
            ['slot_number' => 3, 'start_time' => '08:50:00', 'end_time' => '09:30:00', 'is_break' => false, 'label' => 'Period 3'],
            ['slot_number' => 4, 'start_time' => '09:30:00', 'end_time' => '10:10:00', 'is_break' => false, 'label' => 'Period 4'],
            
            // Interval
            ['slot_number' => 99, 'start_time' => '10:10:00', 'end_time' => '10:30:00', 'is_break' => true, 'label' => 'Interval'],
            
            ['slot_number' => 5, 'start_time' => '10:30:00', 'end_time' => '11:10:00', 'is_break' => false, 'label' => 'Period 5'],
            ['slot_number' => 6, 'start_time' => '11:10:00', 'end_time' => '11:50:00', 'is_break' => false, 'label' => 'Period 6'],
            ['slot_number' => 7, 'start_time' => '11:50:00', 'end_time' => '12:30:00', 'is_break' => false, 'label' => 'Period 7'],
            ['slot_number' => 8, 'start_time' => '12:30:00', 'end_time' => '13:10:00', 'is_break' => false, 'label' => 'Period 8'],
        ];

        DB::table('time_slots')->insert($slots);
    }

    public function down(): void
    {
        // No reverse for data fix
        DB::table('time_slots')->truncate();
    }
};
