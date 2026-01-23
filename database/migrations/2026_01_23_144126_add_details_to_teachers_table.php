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
            $table->string('title')->after('id')->nullable(); // Rev/Mr/Mrs/Ms
            $table->date('dob')->after('gender')->nullable();
            $table->text('address')->after('dob')->nullable();
            $table->string('epf_no')->after('employee_id')->nullable();
            $table->string('pension_no')->after('epf_no')->nullable();
            $table->string('service_grade')->after('designation')->nullable(); // Class 1, 2-I, etc.
            $table->date('date_joined_school')->after('appointment_date')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('teachers', function (Blueprint $table) {
            $table->dropColumn([
                'title',
                'dob',
                'address',
                'epf_no',
                'pension_no',
                'service_grade',
                'date_joined_school'
            ]);
        });
    }
};
