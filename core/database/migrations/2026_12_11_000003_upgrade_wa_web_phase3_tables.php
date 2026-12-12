<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('wa-web-bulk-send-logs')) {
            Schema::table('wa-web-bulk-send-logs', function (Blueprint $table) {
                if (!Schema::hasColumn('wa-web-bulk-send-logs', 'device_ids')) {
                    $table->json('device_ids')->nullable()->after('wa_device_id');
                }
                if (!Schema::hasColumn('wa-web-bulk-send-logs', 'message_type')) {
                    $table->string('message_type', 30)->default('text')->after('title');
                }
                if (!Schema::hasColumn('wa-web-bulk-send-logs', 'template_id')) {
                    $table->unsignedBigInteger('template_id')->nullable()->after('message_type');
                }
                if (!Schema::hasColumn('wa-web-bulk-send-logs', 'meta')) {
                    $table->json('meta')->nullable()->after('payload');
                }
                if (!Schema::hasColumn('wa-web-bulk-send-logs', 'results_json')) {
                    $table->longText('results_json')->nullable()->after('meta');
                }
            });
        }

        if (Schema::hasTable('wa-web-campaigns')) {
            Schema::table('wa-web-campaigns', function (Blueprint $table) {
                if (!Schema::hasColumn('wa-web-campaigns', 'wa_web_group_id')) {
                    $table->unsignedBigInteger('wa_web_group_id')->nullable()->index()->after('wa_device_id');
                }
                if (!Schema::hasColumn('wa-web-campaigns', 'template_id')) {
                    $table->unsignedBigInteger('template_id')->nullable()->after('message_type');
                }
                if (!Schema::hasColumn('wa-web-campaigns', 'meta')) {
                    $table->json('meta')->nullable()->after('media_path');
                }
                if (!Schema::hasColumn('wa-web-campaigns', 'timezone')) {
                    $table->string('timezone', 60)->nullable()->after('scheduled_at');
                }
                if (!Schema::hasColumn('wa-web-campaigns', 'is_processing')) {
                    $table->boolean('is_processing')->default(false)->after('status');
                }
                if (!Schema::hasColumn('wa-web-campaigns', 'last_run_at')) {
                    $table->timestamp('last_run_at')->nullable()->after('is_processing');
                }
                if (!Schema::hasColumn('wa-web-campaigns', 'pause_reason')) {
                    $table->text('pause_reason')->nullable()->after('last_run_at');
                }
            });
        }

        if (Schema::hasTable('wa-web-auto-replies')) {
            Schema::table('wa-web-auto-replies', function (Blueprint $table) {
                if (!Schema::hasColumn('wa-web-auto-replies', 'keywords')) {
                    $table->json('keywords')->nullable()->after('keyword');
                }
                if (!Schema::hasColumn('wa-web-auto-replies', 'message_type')) {
                    $table->string('message_type', 30)->default('text')->after('match_type');
                }
                if (!Schema::hasColumn('wa-web-auto-replies', 'template_id')) {
                    $table->unsignedBigInteger('template_id')->nullable()->after('message_type');
                }
                if (!Schema::hasColumn('wa-web-auto-replies', 'meta')) {
                    $table->json('meta')->nullable()->after('media_path');
                }
                $table->text('reply_text')->nullable()->change();
            });
        }

        if (Schema::hasTable('wa-web-quick-replies')) {
            Schema::table('wa-web-quick-replies', function (Blueprint $table) {
                if (!Schema::hasColumn('wa-web-quick-replies', 'wa_device_id')) {
                    $table->unsignedBigInteger('wa_device_id')->nullable()->index()->after('user_id');
                }
                if (!Schema::hasColumn('wa-web-quick-replies', 'type')) {
                    $table->string('type', 30)->default('text')->after('title');
                }
                if (!Schema::hasColumn('wa-web-quick-replies', 'meta')) {
                    $table->json('meta')->nullable()->after('message');
                }
            });
        }

        if (Schema::hasTable('wa-web-warmers')) {
            Schema::table('wa-web-warmers', function (Blueprint $table) {
                if (!Schema::hasColumn('wa-web-warmers', 'dataset')) {
                    $table->json('dataset')->nullable()->after('messages_json');
                }
            });
        }

        if (!Schema::hasTable('wa-web-warmer-logs')) {
            Schema::create('wa-web-warmer-logs', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('wa_web_warmer_id')->index();
                $table->unsignedBigInteger('sender_device_id')->nullable();
                $table->unsignedBigInteger('receiver_device_id')->nullable();
                $table->text('message');
                $table->string('status', 30)->default('sent');
                $table->text('error_message')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('wa-web-warmer-logs');

        $tableDrops = [
            'wa-web-warmers'        => ['dataset'],
            'wa-web-quick-replies'  => ['wa_device_id', 'type', 'meta'],
            'wa-web-auto-replies'   => ['keywords', 'message_type', 'template_id', 'meta'],
            'wa-web-campaigns'      => ['wa_web_group_id', 'template_id', 'meta', 'timezone', 'is_processing', 'last_run_at', 'pause_reason'],
            'wa-web-bulk-send-logs' => ['device_ids', 'message_type', 'template_id', 'meta', 'results_json'],
        ];

        foreach ($tableDrops as $table => $cols) {
            if (!Schema::hasTable($table)) {
                continue;
            }
            Schema::table($table, function (Blueprint $bp) use ($table, $cols) {
                $existing = array_values(array_filter($cols, fn ($c) => Schema::hasColumn($table, $c)));
                if ($existing !== []) {
                    $bp->dropColumn($existing);
                }
            });
        }
    }
};
