<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subjects', function (Blueprint $table) {
            $table->string('category')->nullable()->after('color');
            // Categories: core, basket_1, basket_2, basket_3, al_science, al_arts, al_commerce, al_technology
            $table->string('category_label')->nullable()->after('category');
            // Sinhala labels: මූලික විෂයන්, පළමු කාණ්ඩය, දෙවන කාණ්ඩය, තෙවන කාණ්ඩය
            $table->integer('default_periods')->default(2)->after('category_label');
        });
    }

    public function down(): void
    {
        Schema::table('subjects', function (Blueprint $table) {
            $table->dropColumn(['category', 'category_label', 'default_periods']);
        });
    }
};
