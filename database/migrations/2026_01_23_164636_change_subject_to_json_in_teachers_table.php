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
            // Drop and re-add to ensure clean slate for array
            $table->dropColumn('subject');
        });

        Schema::table('teachers', function (Blueprint $table) {
            $table->json('subject')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('teachers', function (Blueprint $table) {
            $table->dropColumn('subject');
        });

        Schema::table('teachers', function (Blueprint $table) {
            $table->string('subject')->nullable();
        });
    }
};
