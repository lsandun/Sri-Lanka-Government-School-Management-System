<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Create Subjects Table
        if (!Schema::hasTable('subjects')) {
            Schema::create('subjects', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->string('code')->nullable(); // e.g., MATH, SCI
                $table->string('color')->default('#4a5568'); // For UI coloring
                $table->timestamps();
            });
        }

        // 2. Create Grades Table
        if (!Schema::hasTable('grades')) {
            Schema::create('grades', function (Blueprint $table) {
                $table->id();
                $table->string('name'); // e.g., "6", "12-Bio"
                $table->integer('level')->default(0); // For sorting (6, 7, 8...)
                $table->timestamps();
            });
        }

        // 3. Create Classes Table (Linked to Grades)
        if (!Schema::hasTable('classes')) { // Note: Assuming table name is 'classes' or 'school_classes'
            Schema::create('classes', function (Blueprint $table) {
                $table->id();
                $table->string('name'); // e.g., "A", "B"
                $table->foreignId('grade_id')->constrained('grades')->cascadeOnDelete();
                $table->timestamps();
            });
        }

        // 4. Update Teachers Table (Add Workload Columns)
        if (Schema::hasTable('teachers')) {
            Schema::table('teachers', function (Blueprint $table) {
                if (!Schema::hasColumn('teachers', 'max_periods_per_day')) {
                    $table->integer('max_periods_per_day')->default(6);
                }
                if (!Schema::hasColumn('teachers', 'max_periods_per_week')) {
                    $table->integer('max_periods_per_week')->default(30);
                }
            });
        }

        // 5. Create Teacher-Subject Pivot (Qualifications)
        if (!Schema::hasTable('teacher_subject')) {
            Schema::create('teacher_subject', function (Blueprint $table) {
                $table->id();
                $table->foreignId('teacher_id')->constrained('teachers')->cascadeOnDelete();
                $table->foreignId('subject_id')->constrained('subjects')->cascadeOnDelete();
                $table->boolean('is_primary')->default(false); // Main subject
                $table->timestamps();
                $table->unique(['teacher_id', 'subject_id']);
            });
        }

        // 6. Create Grade-Subject Pivot (Curriculum)
        if (!Schema::hasTable('grade_subject')) {
            Schema::create('grade_subject', function (Blueprint $table) {
                $table->id();
                $table->foreignId('grade_id')->constrained('grades')->cascadeOnDelete();
                $table->foreignId('subject_id')->constrained('subjects')->cascadeOnDelete();
                $table->integer('periods_per_week')->default(5);
                $table->boolean('is_mandatory')->default(true);
                $table->timestamps();
                $table->unique(['grade_id', 'subject_id']);
            });
        }

        // 7. Create Matrix Allocation Table (The Core Table)
        if (!Schema::hasTable('class_subject_teachers')) {
            Schema::create('class_subject_teachers', function (Blueprint $table) {
                $table->id();
                $table->foreignId('class_id')->constrained('classes')->cascadeOnDelete();
                $table->foreignId('subject_id')->constrained('subjects')->cascadeOnDelete();
                $table->foreignId('teacher_id')->constrained('teachers')->cascadeOnDelete();
                // We assume academic_year is handled via logic or a global setting for now
                $table->integer('academic_year_id')->nullable(); 
                $table->timestamps();

                // Ensure one teacher per subject per class (unless split, but let's keep simple)
                $table->unique(['class_id', 'subject_id', 'academic_year_id'], 'unique_cls_subj_yr');
            });
        }

        // 8. Add Indexes to Timetable Entries (Performance)
        if (Schema::hasTable('timetable_entries')) {
            Schema::table('timetable_entries', function (Blueprint $table) {
                // Wrap in try-catch in case indexes exist, or check logic
                // Here we just add simple indexes if not present
                // Note: SQLite doesn't support 'hasIndex' easily in Laravel < 10, so we just try/catch or skip if unsure.
                // For safety, we will just add index on foreign keys if columns exist
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('class_subject_teachers');
        Schema::dropIfExists('grade_subject');
        Schema::dropIfExists('teacher_subject');
        
        if (Schema::hasTable('teachers')) {
            Schema::table('teachers', function (Blueprint $table) {
                $table->dropColumn(['max_periods_per_day', 'max_periods_per_week']);
            });
        }

        Schema::dropIfExists('classes');
        Schema::dropIfExists('grades');
        Schema::dropIfExists('subjects');
    }
};
