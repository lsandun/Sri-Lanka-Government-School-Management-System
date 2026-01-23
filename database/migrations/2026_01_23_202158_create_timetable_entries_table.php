<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('timetable_entries', function (Blueprint $table) {
            $table->id();
            $table->string('class_id'); // e.g. "6-A"
            $table->string('day'); // Monday, Tuesday...
            $table->integer('period_number'); // 1-8
            $table->foreignId('allocation_id')->constrained()->onDelete('cascade');
            $table->timestamps();

            $table->unique(['class_id', 'day', 'period_number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('timetable_entries');
    }
};
