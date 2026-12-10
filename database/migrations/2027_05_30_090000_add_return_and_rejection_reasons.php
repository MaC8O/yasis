<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Usability review LEAD-4 and HR-2 (owner's decision, 11 December 2026): an optional reason when
 * the Principal returns a promotion batch or a transcript, and when HR rejects a leave request.
 * The person affected sees it, and it is in the audit entry. Nullable: older decisions have none.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('promotion_batches', function (Blueprint $table) {
            $table->string('return_reason', 500)->nullable()->after('principal_approved_at');
        });
        Schema::table('document_requests', function (Blueprint $table) {
            $table->string('return_reason', 500)->nullable()->after('principal_approved_at');
        });
        Schema::table('leave_requests', function (Blueprint $table) {
            $table->string('rejection_reason', 500)->nullable()->after('decided_at');
        });
    }

    public function down(): void
    {
        Schema::table('promotion_batches', fn (Blueprint $table) => $table->dropColumn('return_reason'));
        Schema::table('document_requests', fn (Blueprint $table) => $table->dropColumn('return_reason'));
        Schema::table('leave_requests', fn (Blueprint $table) => $table->dropColumn('rejection_reason'));
    }
};
