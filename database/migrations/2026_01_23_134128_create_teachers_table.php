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
        Schema::create('teachers', function (Blueprint $table) {
            $table->id();
            $table->string('employee_id')->unique(); // Staff ID / EPF
            $table->string('full_name');
            $table->string('nic')->unique();
            $table->string('gender'); // Male/Female
            $table->string('designation'); // Principal, Teacher, etc.
            $table->string('subject')->nullable();
            $table->string('phone');
            $table->string('email')->nullable();
            $table->date('appointment_date');
            $table->string('photo_path')->nullable();
            $table->string('status')->default('Active'); // Active, Retired, Transferred
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('teachers');
    }
};
