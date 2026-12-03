<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Online registration R3: one-time reset codes for guardian and student accounts, issued by the
 * Registrar or the Admin and passed on by phone or Viber. Only the hash is kept. A code lasts 24
 * hours, is cancelled after 5 wrong tries or when a new one is issued, and is used once.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('password_reset_codes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('code_hash');
            $table->foreignId('issued_by')->constrained('users');
            $table->dateTime('expires_at');
            $table->unsignedTinyInteger('failed_attempts')->default(0);
            $table->dateTime('used_at')->nullable();
            $table->dateTime('cancelled_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'used_at', 'cancelled_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('password_reset_codes');
    }
};
