<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('exams', function (Blueprint $table) {
            $table->id();
            $table->string('name'); // e.g. "Term 1 Exam 2026", "O/L 2025", "A/L 2025"
            $table->string('type'); // term, ol, al
            $table->integer('year');
            $table->integer('term')->nullable(); // 1, 2, 3 for term exams
            $table->string('grade')->nullable(); // grade level
            $table->timestamps();
        });

        Schema::create('exam_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('exam_id')->constrained('exams')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->string('subject');
            $table->decimal('marks', 5, 2)->nullable();
            $table->string('grade_result')->nullable(); // A, B, C, S, W / F for O/L A/L
            $table->timestamps();

            $table->unique(['exam_id', 'student_id', 'subject']);
        });

        // Google Sheets config storage
        Schema::create('google_sheet_configs', function (Blueprint $table) {
            $table->id();
            $table->string('name'); // e.g. "Student Data Sheet", "Teacher Sheet"
            $table->string('sheet_id'); // Google Sheet ID
            $table->string('sheet_name')->nullable(); // Specific tab name
            $table->string('data_type'); // students, teachers, results
            $table->json('column_mapping')->nullable();
            $table->timestamp('last_synced_at')->nullable();
            $table->string('sync_status')->default('pending'); // pending, syncing, success, error
            $table->text('sync_log')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exam_results');
        Schema::dropIfExists('exams');
        Schema::dropIfExists('google_sheet_configs');
    }
};
