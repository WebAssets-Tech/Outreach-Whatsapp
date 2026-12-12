<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('wa-web-scrape-campaigns')) {
            Schema::create('wa-web-scrape-campaigns', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id')->index();
                $table->string('title', 150);
                $table->string('category', 120);
                $table->string('query', 255);
                $table->string('country', 100)->nullable();
                $table->string('state', 100)->nullable();
                $table->string('city', 100)->nullable();
                $table->string('status', 30)->default('completed');
                $table->unsignedInteger('total_found')->default(0);
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('wa-web-scraped-leads')) {
            Schema::create('wa-web-scraped-leads', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('wa_web_scrape_campaign_id')->index();
                $table->unsignedBigInteger('user_id')->index();
                $table->string('name', 180);
                $table->string('phone', 40)->nullable()->index();
                $table->string('website', 255)->nullable();
                $table->string('address', 255)->nullable();
                $table->decimal('rating', 3, 2)->nullable();
                $table->string('place_id', 120)->nullable();
                $table->json('raw_json')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('wa-web-qa-replies')) {
            Schema::create('wa-web-qa-replies', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id')->index();
                $table->unsignedBigInteger('wa_device_id')->nullable()->index();
                $table->string('question', 255);
                $table->string('match_type', 20)->default('contains');
                $table->string('message_type', 30)->default('text');
                $table->unsignedBigInteger('template_id')->nullable();
                $table->text('answer_text')->nullable();
                $table->json('meta')->nullable();
                $table->integer('priority')->default(0);
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('wa-web-qa-replies');
        Schema::dropIfExists('wa-web-scraped-leads');
        Schema::dropIfExists('wa-web-scrape-campaigns');
    }
};
