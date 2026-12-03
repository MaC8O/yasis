<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Online registration R2: the application form's fields on the student and guardian records.
 *
 * - students: name in Myanmar, nationality, ethnicity, last school, blood type, denomination,
 *   baptism date and NRC (encrypted by the model). Religion stays in religious_background.
 * - guardians: name, occupation, Viber and address. A guardian without an e-mail has no login
 *   until R3 (sign-in by phone), so user_id becomes nullable and the name lives on the guardian
 *   too (backfilled from the user).
 *
 * down() refuses while any guardian has no login, since user_id can't be made required again.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->string('name_my')->nullable()->after('name');
            $table->string('nationality', 60)->nullable()->after('gender');
            $table->string('ethnicity', 60)->nullable()->after('nationality');
            $table->string('last_school')->nullable()->after('ethnicity');
            $table->string('blood_type', 12)->nullable()->after('last_school');
            $table->string('denomination', 60)->nullable()->after('religious_background');
            $table->date('baptism_date')->nullable()->after('denomination');
            $table->text('nrc_number')->nullable()->after('baptism_date');
        });

        Schema::table('guardians', function (Blueprint $table) {
            $table->dropForeign(['user_id']);
        });
        Schema::table('guardians', function (Blueprint $table) {
            $table->foreignId('user_id')->nullable()->change();
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->string('name')->nullable()->after('user_id');
            $table->string('occupation', 100)->nullable()->after('phone');
            $table->string('viber', 30)->nullable()->after('occupation');
            $table->text('address')->nullable()->after('viber');
        });
        DB::statement('UPDATE guardians g JOIN users u ON u.id = g.user_id SET g.name = u.name');
    }

    public function down(): void
    {
        $withoutLogin = DB::table('guardians')->whereNull('user_id')->count();
        if ($withoutLogin > 0) {
            throw new RuntimeException("{$withoutLogin} guardian(s) have no login yet, so user_id can't be made required again. Give them a login or remove them before rolling back.");
        }

        Schema::table('guardians', function (Blueprint $table) {
            $table->dropForeign(['user_id']);
        });
        Schema::table('guardians', function (Blueprint $table) {
            $table->dropColumn(['name', 'occupation', 'viber', 'address']);
            $table->foreignId('user_id')->nullable(false)->change();
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
        });
        Schema::table('students', function (Blueprint $table) {
            $table->dropColumn(['name_my', 'nationality', 'ethnicity', 'last_school', 'blood_type', 'denomination', 'baptism_date', 'nrc_number']);
        });
    }
};
