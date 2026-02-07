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
        Schema::table('teachers', function (Blueprint $table) {
            $table->dropColumn('pension_no');
            $table->string('teacher_reg_no')->nullable()->after('emp_number');
            $table->date('salary_increment_date')->nullable()->after('teacher_reg_no');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('teachers', function (Blueprint $table) {
            $table->string('pension_no')->nullable()->after('epf_no');
            $table->dropColumn(['teacher_reg_no', 'salary_increment_date']);
        });
    }
};
