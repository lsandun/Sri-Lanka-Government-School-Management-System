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
        // 1. Week Days
        Schema::create('week_days', function (Blueprint $table) {
            $table->id();
            $table->string('name'); // Monday, Tuesday...
            $table->integer('day_number')->unique(); // 1=Mon, 7=Sun
            $table->boolean('is_working_day')->default(true);
            $table->timestamps();
        });

        // 2. Time Slots
        Schema::create('time_slots', function (Blueprint $table) {
            $table->id();
            $table->integer('slot_number'); // 1, 2, 3...
            $table->time('start_time');
            $table->time('end_time');
            $table->boolean('is_break')->default(false);
            $table->timestamps();
        });

        // 3. Timetable Entries
        Schema::create('timetable_entries', function (Blueprint $table) {
            $table->id();
            
            // Foreign Keys
            $table->foreignId('class_id')->constrained('classes')->onDelete('cascade');
            $table->foreignId('subject_id')->constrained('subjects')->onDelete('cascade');
            $table->foreignId('teacher_id')->constrained('teachers')->onDelete('cascade');
            $table->foreignId('time_slot_id')->constrained('time_slots')->onDelete('cascade');
            $table->foreignId('week_day_id')->constrained('week_days')->onDelete('cascade');
            
            $table->integer('academic_year_id')->nullable(); // Expandable for future

            $table->timestamps();

            // --- CRITICAL CONSTRAINTS ---

            // Constraint 1: A Class cannot have 2 subjects at the same time
            $table->unique(
                ['class_id', 'time_slot_id', 'week_day_id', 'academic_year_id'], 
                'unique_class_slot'
            );

            // Constraint 2: A Teacher cannot be in 2 places at the same time
            $table->unique(
                ['teacher_id', 'time_slot_id', 'week_day_id', 'academic_year_id'], 
                'unique_teacher_slot'
            );
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('timetable_entries');
        Schema::dropIfExists('time_slots');
        Schema::dropIfExists('week_days');
    }
};
