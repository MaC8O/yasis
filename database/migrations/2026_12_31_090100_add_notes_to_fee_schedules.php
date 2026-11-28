<?php

use App\Support\FeeInstalments;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * §10: two notes the family fee card prints, edited by the Treasurer on the schedule: when fees
     * are payable ("between the 1st and the 15th of the month") and the discount notes from the
     * school's Tuition Discount Schemes document. Plain text, not code.
     */
    public function up(): void
    {
        Schema::table('fee_schedules', function (Blueprint $table) {
            $table->string('payment_note', 255)->nullable()->after('currency');
            $table->text('discount_notes')->nullable()->after('payment_note');
        });
        DB::table('fee_schedules')->update(['payment_note' => FeeInstalments::PAYMENT_NOTE, 'discount_notes' => FeeInstalments::DISCOUNT_NOTES]);
    }

    public function down(): void
    {
        Schema::table('fee_schedules', function (Blueprint $table) {
            $table->dropColumn(['payment_note', 'discount_notes']);
        });
    }
};
