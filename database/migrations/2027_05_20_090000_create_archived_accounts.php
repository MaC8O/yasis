<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Portal walkthrough PR E: student and guardian accounts the school-year switch deactivated, one row
 * per account and year switched to. Accounts are never deleted; a re-enrolment (by any path)
 * reactivates only the accounts listed here, and closes the row.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('archived_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('academic_year_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 10); // student or guardian
            $table->string('status_before', 10); // Active or Pending: what a re-enrolment restores
            $table->foreignId('archived_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('archived_at');
            $table->timestamp('reactivated_at')->nullable();
            $table->string('reactivated_how', 20)->nullable(); // re-enrolment or by hand
            $table->foreignId('reactivated_enrollment_id')->nullable()->constrained('enrollments')->nullOnDelete();
            $table->timestamps();
            $table->unique(['user_id', 'academic_year_id']);
            $table->index(['academic_year_id', 'reactivated_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('archived_accounts');
    }
};
