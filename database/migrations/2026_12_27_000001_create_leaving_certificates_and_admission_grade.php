<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The grade a learner joined the school in, as written on the certificate ("PLAYGROUP", "FOUR").
        // Free text, because old records use names that are not grade levels in this system.
        Schema::table('learners', function (Blueprint $table) {
            $table->string('admission_grade', 50)->nullable()->after('admission_date');
        });

        // A record of every certificate that was issued.
        Schema::create('leaving_certificates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('learner_id')->constrained()->cascadeOnDelete();
            $table->foreignId('enrollment_id')->nullable()->constrained()->nullOnDelete();
            $table->date('issued_on');
            $table->date('left_on');
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->json('details')->nullable(); // exactly what was printed
            $table->timestamps();

            $table->index('learner_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('leaving_certificates');

        Schema::table('learners', function (Blueprint $table) {
            $table->dropColumn('admission_grade');
        });
    }
};
