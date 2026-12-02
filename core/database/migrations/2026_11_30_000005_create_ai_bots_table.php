<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('ai_bots')) {
            Schema::create('ai_bots', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id')->index();
                $table->string('name', 120);
                $table->string('role', 120)->nullable();
                $table->string('tone', 60)->default('friendly');
                $table->string('provider', 30)->default('default'); // default, openai, gemini
                $table->string('model', 100)->nullable();
                $table->decimal('temperature', 3, 2)->default(0.70);
                $table->unsignedInteger('max_tokens')->default(512);
                $table->unsignedSmallInteger('context_memory_limit')->default(8);
                $table->longText('system_prompt');
                $table->json('personality_traits')->nullable();
                $table->text('fallback_response')->nullable();
                $table->text('handoff_keywords')->nullable();
                $table->unsignedBigInteger('whatsapp_account_id')->nullable()->index();
                $table->unsignedBigInteger('wa_device_id')->nullable()->index();
                $table->string('trigger_mode', 30)->default('all'); // all, keyword, manual
                $table->text('trigger_keywords')->nullable();
                $table->boolean('is_default')->default(false);
                $table->boolean('status')->default(true);
                $table->unsignedInteger('total_replies')->default(0);
                $table->timestamps();
            });
        }

        if (Schema::hasTable('conversations') && !Schema::hasColumn('conversations', 'ai_bot_id')) {
            Schema::table('conversations', function (Blueprint $table) {
                $table->unsignedBigInteger('ai_bot_id')->nullable()->after('ai_reply')->index();
            });
        }

        if (Schema::hasTable('wa-web-chats')) {
            Schema::table('wa-web-chats', function (Blueprint $table) {
                if (!Schema::hasColumn('wa-web-chats', 'ai_bot_id')) {
                    $table->unsignedBigInteger('ai_bot_id')->nullable()->after('unread_count')->index();
                }
                if (!Schema::hasColumn('wa-web-chats', 'ai_paused')) {
                    $table->boolean('ai_paused')->default(false)->after('ai_bot_id');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('wa-web-chats')) {
            Schema::table('wa-web-chats', function (Blueprint $table) {
                $cols = array_filter(['ai_bot_id', 'ai_paused'], fn ($c) => Schema::hasColumn('wa-web-chats', $c));
                if ($cols) {
                    $table->dropColumn($cols);
                }
            });
        }

        if (Schema::hasTable('conversations') && Schema::hasColumn('conversations', 'ai_bot_id')) {
            Schema::table('conversations', function (Blueprint $table) {
                $table->dropColumn('ai_bot_id');
            });
        }

        Schema::dropIfExists('ai_bots');
    }
};
