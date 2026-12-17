<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Controlled reopen (defence follow-up, PR B). The Principal asks to reopen classes of a locked
 * term with a reason, the VP approves, teachers correct, and the Principal freezes them again.
 * Cards that change after release are recorded as revisions (also by the one-mark grade change).
 * Comment and personality edits made while reopened wait in a pending column until the class is
 * frozen again, so families never see a half-finished correction; the published value can be
 * empty meanwhile (a comment or rating first written during a reopen).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('term_reopenings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('term_id')->constrained('terms')->restrictOnDelete();
            $table->text('reason');
            $table->string('status', 20)->default('Requested');
            $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('requested_at');
            $table->foreignId('decided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->text('decision_note')->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('closed_at')->nullable();
            $table->json('close_summary')->nullable();
            $table->timestamps();

            $table->index(['term_id', 'status']);
        });

        Schema::create('term_reopening_sections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('term_reopening_id')->constrained('term_reopenings')->cascadeOnDelete();
            $table->foreignId('section_id')->constrained('sections')->restrictOnDelete();
            $table->json('done_subjects')->nullable();
            $table->timestamps();

            $table->unique(['term_reopening_id', 'section_id']);
        });

        Schema::create('report_card_revisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('term_id')->constrained('terms')->restrictOnDelete();
            $table->foreignId('student_id')->constrained('students')->restrictOnDelete();
            $table->foreignId('section_id')->constrained('sections')->restrictOnDelete();
            $table->foreignId('result_freeze_id')->nullable()->constrained('result_freezes')->restrictOnDelete();
            $table->foreignId('term_reopening_id')->nullable()->constrained('term_reopenings')->restrictOnDelete();
            $table->foreignId('grade_change_request_id')->nullable()->constrained('grade_change_requests')->restrictOnDelete();
            $table->json('changes');
            $table->foreignId('revised_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('revised_at');
            $table->timestamps();

            $table->index(['term_id', 'student_id']);
        });

        Schema::table('report_card_comments', function (Blueprint $table) {
            $table->string('comment', 500)->nullable()->change();
            $table->string('pending_comment', 500)->nullable()->after('comment');
        });

        Schema::table('personality_ratings', function (Blueprint $table) {
            $table->char('rating', 1)->nullable()->change();
            $table->char('pending_rating', 1)->nullable()->after('rating');
        });
    }

    public function down(): void
    {
        // Pending-only rows (nothing published yet) can't go back under NOT NULL: they are dropped.
        \Illuminate\Support\Facades\DB::table('report_card_comments')->whereNull('comment')->delete();
        \Illuminate\Support\Facades\DB::table('personality_ratings')->whereNull('rating')->delete();
        Schema::table('personality_ratings', function (Blueprint $table) {
            $table->dropColumn('pending_rating');
            $table->char('rating', 1)->nullable(false)->change();
        });
        Schema::table('report_card_comments', function (Blueprint $table) {
            $table->dropColumn('pending_comment');
            $table->string('comment', 500)->nullable(false)->change();
        });
        Schema::dropIfExists('report_card_revisions');
        Schema::dropIfExists('term_reopening_sections');
        Schema::dropIfExists('term_reopenings');
    }
};
