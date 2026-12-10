<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Attendance looked up by class and date: the teacher dashboard's "marked today" count, the last two
 * weeks' rate per class and each student's newest records. Without it each of those read the class's
 * whole year (load test, 10 December).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attendance_records', function (Blueprint $table) {
            $table->index(['section_id', 'attendance_date'], 'attendance_records_section_date_index');
        });
    }

    public function down(): void
    {
        Schema::table('attendance_records', function (Blueprint $table) {
            $table->dropIndex('attendance_records_section_date_index');
        });
    }
};
