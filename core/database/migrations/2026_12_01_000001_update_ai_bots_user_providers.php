<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('wa_web_ai_credentials')) {
            Schema::create('wa_web_ai_credentials', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id')->index();
                $table->string('label', 120);
                $table->string('provider', 40); // openai, groq, openrouter, gemini, anthropic, custom
                $table->text('api_key')->nullable();
                $table->string('base_url', 500)->nullable();
                $table->string('default_model', 120)->nullable();
                $table->json('custom_headers')->nullable();
                $table->boolean('status')->default(true);
                $table->timestamps();
            });
        }

        if (Schema::hasTable('ai_bots')) {
            Schema::table('ai_bots', function (Blueprint $table) {
                if (!Schema::hasColumn('ai_bots', 'ai_credential_id')) {
                    $table->unsignedBigInteger('ai_credential_id')->nullable()->after('provider')->index();
                }
                if (!Schema::hasColumn('ai_bots', 'api_key')) {
                    $table->text('api_key')->nullable()->after('model');
                }
                if (!Schema::hasColumn('ai_bots', 'base_url')) {
                    $table->string('base_url', 500)->nullable()->after('api_key');
                }
                if (!Schema::hasColumn('ai_bots', 'custom_headers')) {
                    $table->json('custom_headers')->nullable()->after('base_url');
                }
                if (Schema::hasColumn('ai_bots', 'whatsapp_account_id')) {
                    $table->dropColumn('whatsapp_account_id');
                }
            });
        }

        if (Schema::hasTable('conversations') && Schema::hasColumn('conversations', 'ai_bot_id')) {
            Schema::table('conversations', function (Blueprint $table) {
                $table->dropColumn('ai_bot_id');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('conversations') && !Schema::hasColumn('conversations', 'ai_bot_id')) {
            Schema::table('conversations', function (Blueprint $table) {
                $table->unsignedBigInteger('ai_bot_id')->nullable()->after('ai_reply')->index();
            });
        }

        if (Schema::hasTable('ai_bots')) {
            Schema::table('ai_bots', function (Blueprint $table) {
                if (!Schema::hasColumn('ai_bots', 'whatsapp_account_id')) {
                    $table->unsignedBigInteger('whatsapp_account_id')->nullable()->after('handoff_keywords')->index();
                }
                $cols = array_filter(
                    ['ai_credential_id', 'api_key', 'base_url', 'custom_headers'],
                    fn ($c) => Schema::hasColumn('ai_bots', $c)
                );
                if ($cols) {
                    $table->dropColumn($cols);
                }
            });
        }

        Schema::dropIfExists('wa_web_ai_credentials');
    }
};
