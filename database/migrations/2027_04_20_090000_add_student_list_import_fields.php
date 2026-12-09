<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * C8, the school's student list: the columns that had no field yet. The admission number ("Ad. No")
 * and the church (in brackets after the religion) on the student; on a guardian, a contact e-mail
 * that is never a sign-in, any phone numbers after the first two, and a flag for the Registrar:
 * the list doesn't say which parent a phone number or the e-mail belongs to.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->string('admission_number', 20)->nullable()->after('admission_date');
            $table->string('church', 100)->nullable()->after('denomination');
        });
        Schema::table('guardians', function (Blueprint $table) {
            $table->string('contact_email')->nullable()->after('viber');
            $table->string('other_phones', 255)->nullable()->after('contact_email');
            $table->boolean('contact_to_check')->default(false)->after('other_phones');
        });
    }

    public function down(): void
    {
        Schema::table('guardians', function (Blueprint $table) {
            $table->dropColumn(['contact_email', 'other_phones', 'contact_to_check']);
        });
        Schema::table('students', function (Blueprint $table) {
            $table->dropColumn(['admission_number', 'church']);
        });
    }
};
