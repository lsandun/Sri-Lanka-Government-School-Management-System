<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Drop the overly strict unique constraints on timetable_entries.
     *
     * The unique_cls_day_slot (class_id, week_day_id, time_slot_id) and
     * unique_class_slot (class_id, time_slot_id, week_day_id, academic_year_id)
     * constraints prevent basket/parallel subjects from sharing the same
     * class slot (which is intentional — students pick ONE option).
     *
     * The unique_teacher_slot constraint remains to prevent double-booking teachers.
     * Application-level conflict checking (in-memory maps + isSafe()) handles
     * class-slot uniqueness for non-basket subjects.
     */
    public function up(): void
    {
        Schema::table('timetable_entries', function (Blueprint $table) {
            // Drop the constraint added in 2026_01_27 migration
            $table->dropUnique('unique_cls_day_slot');
        });

        // For SQLite, we need to check if unique_class_slot exists before dropping
        // The original migration created it on (class_id, time_slot_id, week_day_id, academic_year_id)
        Schema::table('timetable_entries', function (Blueprint $table) {
            $table->dropUnique('unique_class_slot');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Re-add constraints (after cleaning duplicates)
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
                ->where('id', '<', $dup->latest_id)
                ->delete();
        }

        Schema::table('timetable_entries', function (Blueprint $table) {
            $table->unique(['class_id', 'week_day_id', 'time_slot_id'], 'unique_cls_day_slot');
            $table->unique(['class_id', 'time_slot_id', 'week_day_id', 'academic_year_id'], 'unique_class_slot');
        });
    }
};
