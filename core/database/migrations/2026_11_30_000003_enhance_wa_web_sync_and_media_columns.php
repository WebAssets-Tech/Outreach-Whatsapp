<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('wa-devices')) {
            Schema::table('wa-devices', function (Blueprint $table) {
                if (!Schema::hasColumn('wa-devices', 'auto_sync_enabled')) {
                    $table->boolean('auto_sync_enabled')->default(false)->after('pairing_code');
                }
                if (!Schema::hasColumn('wa-devices', 'sync_chats_limit')) {
                    $table->unsignedSmallInteger('sync_chats_limit')->default(5)->after('auto_sync_enabled');
                }
                if (!Schema::hasColumn('wa-devices', 'sync_download_messages')) {
                    $table->boolean('sync_download_messages')->default(true)->after('sync_chats_limit');
                }
                if (!Schema::hasColumn('wa-devices', 'sync_messages_limit')) {
                    $table->unsignedSmallInteger('sync_messages_limit')->default(10)->after('sync_download_messages');
                }
                if (!Schema::hasColumn('wa-devices', 'profile_picture_url')) {
                    $table->text('profile_picture_url')->nullable()->after('push_name');
                }
            });
        }

        if (Schema::hasTable('wa-web-chats')) {
            Schema::table('wa-web-chats', function (Blueprint $table) {
                if (!Schema::hasColumn('wa-web-chats', 'profile_picture_url')) {
                    $table->text('profile_picture_url')->nullable()->after('name');
                }
                if (!Schema::hasColumn('wa-web-chats', 'last_message_text')) {
                    $table->text('last_message_text')->nullable()->after('is_group');
                }
                if (!Schema::hasColumn('wa-web-chats', 'last_message_type')) {
                    $table->string('last_message_type', 30)->default('text')->after('last_message_text');
                }
            });
        }

        if (Schema::hasTable('wa-web-messages')) {
            Schema::table('wa-web-messages', function (Blueprint $table) {
                if (!Schema::hasColumn('wa-web-messages', 'sender_name')) {
                    $table->string('sender_name', 150)->nullable()->after('direction');
                }
                if (!Schema::hasColumn('wa-web-messages', 'file_name')) {
                    $table->string('file_name', 255)->nullable()->after('media_mime');
                }
            });
        }
    }

    public function down(): void
    {
        //
    }
};
