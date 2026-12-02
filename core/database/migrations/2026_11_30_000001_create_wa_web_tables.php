<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('wa-devices')) {
            Schema::create('wa-devices', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id')->index();
                $table->string('session_id', 100)->unique();
                $table->string('title', 120);
                $table->string('phone_number', 40)->nullable();
                $table->string('push_name', 120)->nullable();
                $table->string('status', 30)->default('disconnected'); // disconnected, connecting, authenticated
                $table->longText('qr_code')->nullable();
                $table->string('pairing_code', 32)->nullable();
                $table->timestamp('last_connected_at')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('wa-web-chats')) {
            Schema::create('wa-web-chats', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id')->index();
                $table->unsignedBigInteger('wa_device_id')->index();
                $table->string('jid', 120);
                $table->string('phone_number', 40)->nullable();
                $table->string('name', 150)->nullable();
                $table->unsignedInteger('unread_count')->default(0);
                $table->boolean('is_group')->default(false);
                $table->timestamp('last_message_at')->nullable();
                $table->timestamps();

                $table->unique(['wa_device_id', 'jid'], 'wa_web_chats_device_jid_unique');
            });
        }

        if (!Schema::hasTable('wa-web-messages')) {
            Schema::create('wa-web-messages', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('wa_device_id')->index();
                $table->unsignedBigInteger('wa_web_chat_id')->index();
                $table->string('whatsapp_message_id', 150)->nullable()->index();
                $table->string('direction', 10)->default('out'); // in, out
                $table->string('type', 30)->default('text'); // text, image, video, audio, document
                $table->longText('body')->nullable();
                $table->string('media_path', 255)->nullable();
                $table->string('media_mime', 100)->nullable();
                $table->string('status', 30)->default('pending'); // pending, sent, delivered, read, failed
                $table->timestamp('sent_at')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('wa-web-templates')) {
            Schema::create('wa-web-templates', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id')->index();
                $table->string('title', 120);
                $table->string('type', 30)->default('text'); // text, image, video, audio, document
                $table->longText('body')->nullable();
                $table->string('media_path', 255)->nullable();
                $table->json('variables')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('wa-web-customers')) {
            Schema::create('wa-web-customers', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id')->index();
                $table->unsignedBigInteger('wa_device_id')->nullable()->index();
                $table->string('name', 150)->nullable();
                $table->string('phone', 40);
                $table->string('source', 50)->default('manual'); // manual, csv, device
                $table->json('meta')->nullable();
                $table->timestamps();

                $table->unique(['user_id', 'phone'], 'wa_web_customers_user_phone_unique');
            });
        }

        if (!Schema::hasTable('wa-web-groups')) {
            Schema::create('wa-web-groups', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id')->index();
                $table->string('name', 120);
                $table->string('description', 255)->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('wa-web-customer-group')) {
            Schema::create('wa-web-customer-group', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('wa_web_group_id')->index();
                $table->unsignedBigInteger('wa_web_customer_id')->index();
                $table->timestamps();

                $table->unique(['wa_web_group_id', 'wa_web_customer_id'], 'wa_web_group_customer_unique');
            });
        }

        if (!Schema::hasTable('wa-web-bulk-send-logs')) {
            Schema::create('wa-web-bulk-send-logs', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id')->index();
                $table->unsignedBigInteger('wa_device_id')->index();
                $table->string('title', 150)->nullable();
                $table->unsignedInteger('total')->default(0);
                $table->unsignedInteger('sent')->default(0);
                $table->unsignedInteger('failed')->default(0);
                $table->string('status', 30)->default('completed');
                $table->json('payload')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('wa-web-campaigns')) {
            Schema::create('wa-web-campaigns', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id')->index();
                $table->unsignedBigInteger('wa_device_id')->index();
                $table->string('title', 150);
                $table->string('message_type', 30)->default('text');
                $table->longText('body')->nullable();
                $table->string('media_path', 255)->nullable();
                $table->unsignedInteger('delay_min_sec')->default(3);
                $table->unsignedInteger('delay_max_sec')->default(8);
                $table->timestamp('scheduled_at')->nullable()->index();
                $table->string('status', 30)->default('queued'); // draft, queued, processing, completed, paused
                $table->unsignedInteger('total_count')->default(0);
                $table->unsignedInteger('sent_count')->default(0);
                $table->unsignedInteger('failed_count')->default(0);
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('wa-web-campaign-items')) {
            Schema::create('wa-web-campaign-items', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('wa_web_campaign_id')->index();
                $table->string('recipient_phone', 40);
                $table->string('recipient_name', 150)->nullable();
                $table->string('status', 30)->default('pending'); // pending, sent, failed
                $table->text('error_message')->nullable();
                $table->timestamp('sent_at')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('wa-web-drip-campaigns')) {
            Schema::create('wa-web-drip-campaigns', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id')->index();
                $table->unsignedBigInteger('wa_device_id')->index();
                $table->string('title', 150);
                $table->json('steps_json')->nullable();
                $table->json('template_ids')->nullable();
                $table->boolean('stop_batch')->default(false);
                $table->timestamp('next_run_at')->nullable()->index();
                $table->string('status', 30)->default('active'); // active, paused, completed
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('wa-web-drip-items')) {
            Schema::create('wa-web-drip-items', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('wa_web_drip_campaign_id')->index();
                $table->string('recipient_phone', 40);
                $table->string('recipient_name', 150)->nullable();
                $table->unsignedInteger('current_step')->default(0);
                $table->timestamp('next_send_at')->nullable()->index();
                $table->string('status', 30)->default('pending'); // pending, completed, failed
                $table->text('error_message')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('wa-web-warmers')) {
            Schema::create('wa-web-warmers', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id')->index();
                $table->string('title', 150);
                $table->json('device_ids');
                $table->json('messages_json');
                $table->unsignedInteger('interval_minutes')->default(30);
                $table->unsignedInteger('daily_limit')->default(20);
                $table->unsignedInteger('sent_today')->default(0);
                $table->boolean('is_active')->default(true);
                $table->timestamp('last_run_at')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('wa-web-quick-replies')) {
            Schema::create('wa-web-quick-replies', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id')->index();
                $table->string('title', 120);
                $table->text('message');
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('wa-web-auto-replies')) {
            Schema::create('wa-web-auto-replies', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id')->index();
                $table->unsignedBigInteger('wa_device_id')->nullable()->index();
                $table->string('keyword', 150);
                $table->string('match_type', 20)->default('contains'); // exact, contains
                $table->text('reply_text');
                $table->string('media_path', 255)->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('wa-web-apps')) {
            Schema::create('wa-web-apps', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id')->index();
                $table->unsignedBigInteger('wa_device_id')->index();
                $table->string('name', 120);
                $table->string('app_key', 80)->unique();
                $table->string('auth_key', 80);
                $table->string('webhook_url', 255)->nullable();
                $table->boolean('status')->default(true);
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('wa-web-app-logs')) {
            Schema::create('wa-web-app-logs', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('wa_web_app_id')->index();
                $table->string('recipient_phone', 40);
                $table->text('message')->nullable();
                $table->string('status', 30)->default('sent');
                $table->text('response_payload')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        $tables = [
            'wa-web-app-logs',
            'wa-web-apps',
            'wa-web-auto-replies',
            'wa-web-quick-replies',
            'wa-web-warmers',
            'wa-web-drip-items',
            'wa-web-drip-campaigns',
            'wa-web-campaign-items',
            'wa-web-campaigns',
            'wa-web-bulk-send-logs',
            'wa-web-customer-group',
            'wa-web-groups',
            'wa-web-customers',
            'wa-web-templates',
            'wa-web-messages',
            'wa-web-chats',
            'wa-devices',
        ];

        foreach ($tables as $table) {
            Schema::dropIfExists($table);
        }
    }
};
