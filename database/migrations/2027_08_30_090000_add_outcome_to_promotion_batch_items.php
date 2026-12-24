<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What happened to each student when a promotion batch was applied: Applied, Kept (already placed in
 * a later school year, that class is kept) or Skipped (with the reason). Null: applied before this
 * was recorded, or not applied yet.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('promotion_batch_items', function (Blueprint $table) {
            $table->string('outcome', 20)->nullable()->after('override_reason');
            $table->string('skip_reason', 40)->nullable()->after('outcome');
            $table->foreignId('kept_section_id')->nullable()->after('skip_reason')->constrained('sections')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('promotion_batch_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('kept_section_id');
            $table->dropColumn(['outcome', 'skip_reason']);
        });
    }
};
