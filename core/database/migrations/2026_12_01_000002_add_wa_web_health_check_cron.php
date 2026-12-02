<?php

use App\Constants\Status;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('wa-devices') && !Schema::hasColumn('wa-devices', 'last_health_check_at')) {
            Schema::table('wa-devices', function (Blueprint $table) {
                $table->timestamp('last_health_check_at')->nullable()->after('last_connected_at');
            });
        }

        if (Schema::hasTable('cron_jobs')) {
            if (!DB::table('cron_jobs')->where('alias', 'wa_web_session_health_check')->exists()) {
                DB::table('cron_jobs')->insert([
                    'name'             => 'WA Web Session Health Check',
                    'alias'            => 'wa_web_session_health_check',
                    'action'           => json_encode(['\App\Http\Controllers\WaWeb\CronController', 'checkDeviceConnections']),
                    'url'              => '',
                    'cron_schedule_id' => 1,
                    'next_run'         => now(),
                    'last_run'         => now(),
                    'is_running'       => Status::YES,
                    'is_default'       => Status::YES,
                    'created_at'       => now(),
                    'updated_at'       => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('cron_jobs')) {
            DB::table('cron_jobs')->where('alias', 'wa_web_session_health_check')->delete();
        }

        if (Schema::hasTable('wa-devices') && Schema::hasColumn('wa-devices', 'last_health_check_at')) {
            Schema::table('wa-devices', function (Blueprint $table) {
                $table->dropColumn('last_health_check_at');
            });
        }
    }
};
