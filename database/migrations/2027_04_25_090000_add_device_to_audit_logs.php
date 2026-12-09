<?php

use App\Support\DeviceDescription;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A short browser and device description on each audit entry ("Chrome on Android"), worked out
 * from the stored user agent. It is not part of the entry's hash: the hash already covers the full
 * user agent it comes from, so filling it in for older entries leaves the chain verifying.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('audit_logs', function (Blueprint $table) {
            $table->string('device', DeviceDescription::MAX)->nullable()->after('user_agent');
        });

        $filled = 0;
        DB::table('audit_logs')->whereNotNull('user_agent')->whereNull('device')->orderBy('id')->select(['id', 'user_agent'])
            ->chunkById(500, function ($rows) use (&$filled) {
                foreach ($rows->groupBy(fn ($r) => DeviceDescription::from($r->user_agent)) as $device => $group) {
                    if ($device !== '') {
                        DB::table('audit_logs')->whereIn('id', $group->pluck('id'))->update(['device' => $device]);
                        $filled += $group->count();
                    }
                }
            });
        echo "  Audit entries given a browser and device: {$filled}.".PHP_EOL;
    }

    public function down(): void
    {
        Schema::table('audit_logs', function (Blueprint $table) {
            $table->dropColumn('device');
        });
    }
};
