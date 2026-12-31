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
        // NB:
        // Term dates change every year, so they are set on screen (Academic years > Term dates).
        // They stay empty until you set them, and nothing else depends on them yet except
        // the "termly" option of the admissions report.

        Schema::table('terms', function (Blueprint $table) {
            $table->date('start_date')->nullable()->after('number');
            $table->date('end_date')->nullable()->after('start_date');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('terms', function (Blueprint $table) {
            $table->dropColumn(['start_date', 'end_date']);
        });
    }
};
