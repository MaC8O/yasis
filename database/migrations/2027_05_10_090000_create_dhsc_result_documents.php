<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * DHSC results upload (PR B): MYUM's official result document (a PDF or a picture) attached for a
 * school year, for reference beside the marks entered in ISMS. The file is on the private
 * dhsc_results disk; this row says what it is and who attached it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dhsc_result_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('academic_year_id')->constrained('academic_years')->restrictOnDelete();
            $table->string('path', 255);
            $table->string('original_name', 255);
            $table->string('mime', 50);
            $table->unsignedInteger('size');
            $table->char('sha256', 64);
            $table->foreignId('uploaded_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dhsc_result_documents');
    }
};
