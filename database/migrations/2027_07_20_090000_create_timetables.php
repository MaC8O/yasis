<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Timetable PR 2: a class's weekly timetables. A version is a draft (at most one per class), published
 * from a date (its `effective_until` is set when the next one is published), or withdrawn (published,
 * then replaced before it took effect; kept for the record, never looked up). Entries are the periods
 * placed in a version, by ISO day and the bell schedule's period number. The teacher is not stored:
 * it comes from the dated teaching assignment on the day being shown.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('timetable_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('section_id')->constrained('sections')->restrictOnDelete();
            $table->enum('status', ['draft', 'published', 'withdrawn'])->default('draft');
            $table->date('effective_from')->nullable();
            $table->date('effective_until')->nullable();
            $table->foreignId('copied_from_version_id')->nullable()->constrained('timetable_versions')->nullOnDelete();
            $table->string('note', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('published_at')->nullable();
            $table->boolean('draft_key')->storedAs("IF(status = 'draft', 1, NULL)")->nullable();
            $table->timestamps();
            $table->unique(['section_id', 'draft_key'], 'timetable_versions_one_draft');
            $table->index(['section_id', 'status', 'effective_from'], 'timetable_versions_lookup');
        });

        Schema::create('timetable_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('timetable_version_id')->constrained('timetable_versions')->cascadeOnDelete();
            $table->unsignedTinyInteger('day');
            $table->unsignedTinyInteger('period_number');
            $table->foreignId('subject_id')->constrained('subjects')->restrictOnDelete();
            $table->string('track', 20)->nullable();
            $table->boolean('joins_previous')->default(false);
            $table->string('room', 40)->nullable();
            $table->timestamps();
            $table->unique(['timetable_version_id', 'day', 'period_number', 'subject_id'], 'timetable_entries_cell_subject');
            $table->index(['day', 'period_number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('timetable_entries');
        Schema::dropIfExists('timetable_versions');
    }
};
