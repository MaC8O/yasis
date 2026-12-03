<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Online registration R3: sign-in without e-mail. users.email becomes nullable (still unique when
 * present: MySQL allows many NULLs under a unique index) and users.login_phone holds a guardian's
 * phone login, normalised by App\Support\PhoneNumber (digits only, +95 read as a leading 0).
 *
 * down() refuses while any account has no e-mail, since email can't be made required again.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('email')->nullable()->change();
            $table->string('login_phone', 20)->nullable()->unique()->after('email');
        });
    }

    public function down(): void
    {
        $withoutEmail = DB::table('users')->whereNull('email')->count();
        if ($withoutEmail > 0) {
            throw new RuntimeException("{$withoutEmail} account(s) have no e-mail, so email can't be made required again. Give them an e-mail or remove them before rolling back.");
        }

        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['login_phone']);
            $table->dropColumn('login_phone');
            $table->string('email')->nullable(false)->change();
        });
    }
};
