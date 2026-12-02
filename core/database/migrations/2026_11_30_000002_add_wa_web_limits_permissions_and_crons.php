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
        if (Schema::hasTable('pricing_plans') && !Schema::hasColumn('pricing_plans', 'wa_web_available')) {
            Schema::table('pricing_plans', function (Blueprint $table) {
                $table->boolean('wa_web_available')->default(0)->after('api_available');
                $table->integer('wa_web_device_limit')->default(0)->after('wa_web_available');
                $table->integer('wa_web_campaign_limit')->default(0)->after('wa_web_device_limit');
                $table->integer('wa_web_contact_limit')->default(0)->after('wa_web_campaign_limit');
            });
        }

        if (Schema::hasTable('users') && !Schema::hasColumn('users', 'wa_web_available')) {
            Schema::table('users', function (Blueprint $table) {
                $table->boolean('wa_web_available')->default(0)->after('api_available');
                $table->integer('wa_web_device_limit')->default(0)->after('wa_web_available');
                $table->integer('wa_web_campaign_limit')->default(0)->after('wa_web_device_limit');
                $table->integer('wa_web_contact_limit')->default(0)->after('wa_web_campaign_limit');
            });
        }

        if (Schema::hasTable('agent_permissions')) {
            $permissions = [
                'view wa web overview',
                'view wa web devices',
                'manage wa web devices',
                'view wa web inbox',
                'send wa web message',
                'view wa web campaign',
                'manage wa web campaign',
                'view wa web audience',
                'manage wa web audience',
                'manage wa web automation',
                'manage wa web apps',
            ];

            foreach ($permissions as $perm) {
                if (!DB::table('agent_permissions')->where('name', $perm)->exists()) {
                    DB::table('agent_permissions')->insert([
                        'name'       => $perm,
                        'guard_name' => 'web',
                        'group_name' => 'whatsapp_web',
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }
        }

        if (Schema::hasTable('cron_jobs')) {
            $crons = [
                [
                    'name'   => 'WA Web Campaign Dispatch',
                    'alias'  => 'wa_web_campaign_dispatch',
                    'action' => json_encode(['\App\Http\Controllers\WaWeb\CronController', 'dispatchCampaigns']),
                ],
                [
                    'name'   => 'WA Web Drip Dispatch',
                    'alias'  => 'wa_web_drip_dispatch',
                    'action' => json_encode(['\App\Http\Controllers\WaWeb\CronController', 'dispatchDripCampaigns']),
                ],
                [
                    'name'   => 'WA Web Warmer Runner',
                    'alias'  => 'wa_web_warmer_run',
                    'action' => json_encode(['\App\Http\Controllers\WaWeb\CronController', 'runWarmers']),
                ],
            ];

            foreach ($crons as $cron) {
                if (!DB::table('cron_jobs')->where('alias', $cron['alias'])->exists()) {
                    DB::table('cron_jobs')->insert([
                        'name'             => $cron['name'],
                        'alias'            => $cron['alias'],
                        'action'           => $cron['action'],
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
    }

    public function down(): void
    {
        if (Schema::hasTable('cron_jobs')) {
            DB::table('cron_jobs')->whereIn('alias', [
                'wa_web_campaign_dispatch',
                'wa_web_drip_dispatch',
                'wa_web_warmer_run',
            ])->delete();
        }

        if (Schema::hasTable('agent_permissions')) {
            DB::table('agent_permissions')->where('group_name', 'whatsapp_web')->delete();
        }

        if (Schema::hasTable('users') && Schema::hasColumn('users', 'wa_web_available')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn(['wa_web_available', 'wa_web_device_limit', 'wa_web_campaign_limit', 'wa_web_contact_limit']);
            });
        }

        if (Schema::hasTable('pricing_plans') && Schema::hasColumn('pricing_plans', 'wa_web_available')) {
            Schema::table('pricing_plans', function (Blueprint $table) {
                $table->dropColumn(['wa_web_available', 'wa_web_device_limit', 'wa_web_campaign_limit', 'wa_web_contact_limit']);
            });
        }
    }
};
