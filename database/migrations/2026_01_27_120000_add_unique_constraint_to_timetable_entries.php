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
        // 1. Clean up existing duplicates
        // We identify duplicates by grouping by class, day, and slot.
        // We keep the one with the MAX(id) (the latest one) and delete others.
        
        $duplicates = DB::table('timetable_entries')
            ->select('class_id', 'week_day_id', 'time_slot_id', DB::raw('MAX(id) as latest_id'))
            ->groupBy('class_id', 'week_day_id', 'time_slot_id')
            ->havingRaw('COUNT(*) > 1')
            ->get();

        foreach ($duplicates as $dup) {
            DB::table('timetable_entries')
                ->where('class_id', $dup->class_id)
                ->where('week_day_id', $dup->week_day_id)
                ->where('time_slot_id', $dup->time_slot_id)
                ->where('id', '<', $dup->latest_id) // Delete older entries
                ->delete();
        }

        // 2. Add Unique Constraint
        Schema::table('timetable_entries', function (Blueprint $table) {
            // Using a custom index name to avoid length issues
            $table->unique(['class_id', 'week_day_id', 'time_slot_id'], 'unique_cls_day_slot');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('timetable_entries', function (Blueprint $table) {
            $table->dropUnique('unique_cls_day_slot');
        });
    }
};
