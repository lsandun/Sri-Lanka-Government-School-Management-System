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
        Schema::create('students', function (Blueprint $table) {
            $table->id();
            $table->string('index_number')->unique();
            $table->string('full_name');
            $table->string('grade')->nullable();
            $table->string('class')->nullable();
            $table->string('parent_name')->nullable();
            $table->string('contact_number')->nullable();
            $table->string('photo_path')->nullable();
            $table->string('sync_source')->default('manual'); // manual, google_sheet
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('students');
    }
};
