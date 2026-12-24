<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A student who leaves during the year: a class place can be `Left`, and each time away from the
 * school is its own row (the last school day and, once they are back, the return date).
 *
 * No existing row changes. Rolling back gives every Left place back as Active, as Transfer / Drop
 * left it before, and drops the time-away rows.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE enrollments MODIFY status ENUM('Active','Withdrawn','Completed','Left') NOT NULL DEFAULT 'Active'");

        Schema::create('student_leavings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->enum('kind', ['Transferred', 'Graduated']);
            // The last day at school; it still counts.
            $table->date('last_day');
            // The first day back. Empty while the student is away.
            $table->date('return_date')->nullable();
            // What this leaving changed, so an undo puts back exactly that: enrolment ids, document request ids.
            $table->json('places');
            $table->json('documents');
            $table->foreignId('exit_request_id')->nullable()->constrained('student_exit_requests')->nullOnDelete();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('returned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('returned_at')->nullable();
            $table->foreignId('undone_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('undone_at')->nullable();
            $table->string('undo_reason')->nullable();
            $table->timestamps();
            $table->index(['student_id', 'last_day']);
        });
    }

    public function down(): void
    {
        DB::table('enrollments')->where('status', 'Left')->update(['status' => 'Active']);
        DB::statement("ALTER TABLE enrollments MODIFY status ENUM('Active','Withdrawn','Completed') NOT NULL DEFAULT 'Active'");
        Schema::dropIfExists('student_leavings');
    }
};
