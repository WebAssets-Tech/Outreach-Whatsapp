<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('wa-web-drip-campaigns')) {
            Schema::table('wa-web-drip-campaigns', function (Blueprint $table) {
                if (!Schema::hasColumn('wa-web-drip-campaigns', 'drip_mode')) {
                    $table->string('drip_mode', 30)->default('daily_batch')->after('title');
                }
                if (!Schema::hasColumn('wa-web-drip-campaigns', 'wa_web_group_id')) {
                    $table->unsignedBigInteger('wa_web_group_id')->nullable()->index()->after('wa_device_id');
                }
                if (!Schema::hasColumn('wa-web-drip-campaigns', 'is_device_rotation')) {
                    $table->boolean('is_device_rotation')->default(false)->after('wa_web_group_id');
                }
                if (!Schema::hasColumn('wa-web-drip-campaigns', 'device_ids')) {
                    $table->json('device_ids')->nullable()->after('is_device_rotation');
                }
                if (!Schema::hasColumn('wa-web-drip-campaigns', 'message_type')) {
                    $table->string('message_type', 30)->default('text')->after('device_ids');
                }
                if (!Schema::hasColumn('wa-web-drip-campaigns', 'template_id')) {
                    $table->unsignedBigInteger('template_id')->nullable()->after('message_type');
                }
                if (!Schema::hasColumn('wa-web-drip-campaigns', 'meta')) {
                    $table->json('meta')->nullable()->after('template_ids');
                }
                if (!Schema::hasColumn('wa-web-drip-campaigns', 'has_second_message')) {
                    $table->boolean('has_second_message')->default(false)->after('meta');
                }
                if (!Schema::hasColumn('wa-web-drip-campaigns', 'second_message_type')) {
                    $table->string('second_message_type', 30)->nullable()->after('has_second_message');
                }
                if (!Schema::hasColumn('wa-web-drip-campaigns', 'second_template_id')) {
                    $table->unsignedBigInteger('second_template_id')->nullable()->after('second_message_type');
                }
                if (!Schema::hasColumn('wa-web-drip-campaigns', 'second_meta')) {
                    $table->json('second_meta')->nullable()->after('second_template_id');
                }
                if (!Schema::hasColumn('wa-web-drip-campaigns', 'messages_per_day')) {
                    $table->unsignedInteger('messages_per_day')->default(50)->after('second_meta');
                }
                if (!Schema::hasColumn('wa-web-drip-campaigns', 'delay_min')) {
                    $table->unsignedInteger('delay_min')->default(5)->after('messages_per_day');
                }
                if (!Schema::hasColumn('wa-web-drip-campaigns', 'delay_max')) {
                    $table->unsignedInteger('delay_max')->default(15)->after('delay_min');
                }
                if (!Schema::hasColumn('wa-web-drip-campaigns', 'last_run_at')) {
                    $table->timestamp('last_run_at')->nullable()->after('next_run_at');
                }
                if (!Schema::hasColumn('wa-web-drip-campaigns', 'is_processing')) {
                    $table->boolean('is_processing')->default(false)->after('stop_batch');
                }
                if (!Schema::hasColumn('wa-web-drip-campaigns', 'pause_reason')) {
                    $table->text('pause_reason')->nullable()->after('status');
                }
            });
        }

        if (Schema::hasTable('wa-web-drip-items')) {
            Schema::table('wa-web-drip-items', function (Blueprint $table) {
                if (!Schema::hasColumn('wa-web-drip-items', 'response_meta')) {
                    $table->json('response_meta')->nullable()->after('error_message');
                }
                if (!Schema::hasColumn('wa-web-drip-items', 'sent_at')) {
                    $table->timestamp('sent_at')->nullable()->after('next_send_at');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('wa-web-drip-campaigns')) {
            Schema::table('wa-web-drip-campaigns', function (Blueprint $table) {
                $cols = [
                    'drip_mode', 'wa_web_group_id', 'is_device_rotation', 'device_ids',
                    'message_type', 'template_id', 'meta', 'has_second_message',
                    'second_message_type', 'second_template_id', 'second_meta',
                    'messages_per_day', 'delay_min', 'delay_max', 'last_run_at',
                    'is_processing', 'pause_reason',
                ];
                $existing = array_values(array_filter($cols, fn ($c) => Schema::hasColumn('wa-web-drip-campaigns', $c)));
                if ($existing !== []) {
                    $table->dropColumn($existing);
                }
            });
        }

        if (Schema::hasTable('wa-web-drip-items')) {
            Schema::table('wa-web-drip-items', function (Blueprint $table) {
                $existing = array_values(array_filter(['response_meta', 'sent_at'], fn ($c) => Schema::hasColumn('wa-web-drip-items', $c)));
                if ($existing !== []) {
                    $table->dropColumn($existing);
                }
            });
        }
    }
};
