<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('timetable_entries', function (Blueprint $table) {
            $table->string('period_group')->nullable()->after('academic_year_id');
            $table->integer('period_sequence')->nullable()->after('period_group');
            
            // Index for faster queries on grouped periods
            $table->index('period_group');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('timetable_entries', function (Blueprint $table) {
            $table->dropIndex(['period_group']);
            $table->dropColumn(['period_group', 'period_sequence']);
        });
    }
};
