<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Online registration R2: the office boxes of Part V. One sign-off per box per application, with
 * who signed in ISMS and when. For Chaplain & Disciplinary and Transportation (no ISMS role) the
 * Registrar signs on their behalf and types the name of the person who signed on paper (M7).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('admission_application_signoffs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('admission_application_id')->constrained('admission_applications')->cascadeOnDelete();
            $table->enum('box', ['treasurer', 'chaplain', 'transportation', 'vp_academic', 'principal', 'registrar']);
            $table->foreignId('signed_by')->constrained('users');
            $table->string('signed_for_name')->nullable();
            $table->string('note', 500)->nullable();
            $table->dateTime('signed_at');
            $table->timestamps();
            $table->unique(['admission_application_id', 'box'], 'admission_signoff_box_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admission_application_signoffs');
    }
};
