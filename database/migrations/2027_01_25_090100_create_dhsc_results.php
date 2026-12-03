<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * L5: the Grade 10 result is MYUM's DHSC examination, published in May. The Registrar enters each
 * counted subject's mark; the letters, points, total and class are worked out from the Grade 10
 * scheme and stored. The class can be set by hand to MYUM's printed one, with a reason.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dhsc_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained('students')->restrictOnDelete();
            $table->foreignId('academic_year_id')->constrained('academic_years')->restrictOnDelete();
            $table->foreignId('section_id')->constrained('sections')->restrictOnDelete();
            $table->foreignId('grading_scheme_id')->constrained('grading_schemes')->restrictOnDelete();
            $table->decimal('total_points', 6, 2);
            $table->string('calculated_class', 20)->nullable();
            $table->string('class_label', 20)->nullable();
            $table->boolean('passed');
            $table->string('class_reason', 500)->nullable();
            $table->foreignId('entered_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['student_id', 'academic_year_id']);
        });

        Schema::create('dhsc_result_subjects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dhsc_result_id')->constrained('dhsc_results')->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained('subjects')->restrictOnDelete();
            $table->string('report_label', 60);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->decimal('mark', 5, 2);
            $table->string('letter', 20)->nullable();
            $table->decimal('points', 5, 2)->nullable();
            $table->boolean('is_fail')->default(false);
            $table->timestamps();

            $table->unique(['dhsc_result_id', 'subject_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dhsc_result_subjects');
        Schema::dropIfExists('dhsc_results');
    }
};
