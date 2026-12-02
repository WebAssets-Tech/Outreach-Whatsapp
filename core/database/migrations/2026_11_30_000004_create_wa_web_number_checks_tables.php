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
        if (!Schema::hasTable('wa-web-number-checks')) {
            Schema::create('wa-web-number-checks', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id')->index();
                $table->unsignedBigInteger('wa_device_id')->index();
                $table->string('title', 150);
                $table->string('source', 30)->default('manual'); // manual, csv, group
                $table->string('status', 30)->default('pending'); // pending, processing, completed, failed
                $table->unsignedInteger('total_count')->default(0);
                $table->unsignedInteger('checked_count')->default(0);
                $table->unsignedInteger('valid_count')->default(0);
                $table->unsignedInteger('invalid_count')->default(0);
                $table->text('error_message')->nullable();
                $table->timestamp('completed_at')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('wa-web-number-check-items')) {
            Schema::create('wa-web-number-check-items', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('wa_web_number_check_id')->index();
                $table->string('phone', 40);
                $table->string('name', 150)->nullable();
                $table->string('jid', 120)->nullable();
                $table->boolean('is_registered')->nullable();
                $table->string('status', 30)->default('pending'); // pending, valid, invalid, failed
                $table->text('error_message')->nullable();
                $table->timestamp('checked_at')->nullable();
                $table->timestamps();

                $table->index(['wa_web_number_check_id', 'status'], 'wa_web_num_check_status_idx');
            });
        }

        if (Schema::hasTable('cron_jobs')) {
            if (!DB::table('cron_jobs')->where('alias', 'wa_web_number_check_run')->exists()) {
                DB::table('cron_jobs')->insert([
                    'name'             => 'WA Web Number Checker Runner',
                    'alias'            => 'wa_web_number_check_run',
                    'action'           => json_encode(['\App\Http\Controllers\WaWeb\CronController', 'runNumberChecks']),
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
            DB::table('cron_jobs')->where('alias', 'wa_web_number_check_run')->delete();
        }

        Schema::dropIfExists('wa-web-number-check-items');
        Schema::dropIfExists('wa-web-number-checks');
    }
};
