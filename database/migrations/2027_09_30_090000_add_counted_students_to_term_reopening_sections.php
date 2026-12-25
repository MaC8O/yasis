<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "Count this student again" in a reopen: per class, student id => the undone leavings that no
 * longer count once the class is locked again. One nullable column; no stored row changes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('term_reopening_sections', function (Blueprint $table) {
            $table->json('counted_students')->nullable()->after('done_subjects');
        });
    }

    public function down(): void
    {
        Schema::table('term_reopening_sections', function (Blueprint $table) {
            $table->dropColumn('counted_students');
        });
    }
};
