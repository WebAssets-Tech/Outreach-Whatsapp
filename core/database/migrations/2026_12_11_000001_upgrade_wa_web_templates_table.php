<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('wa-web-templates')) {
            return;
        }

        Schema::table('wa-web-templates', function (Blueprint $table) {
            if (!Schema::hasColumn('wa-web-templates', 'meta')) {
                $table->json('meta')->nullable()->after('variables');
            }
            if (!Schema::hasColumn('wa-web-templates', 'status')) {
                $table->string('status', 20)->default('active')->after('meta');
            }
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('wa-web-templates')) {
            return;
        }

        Schema::table('wa-web-templates', function (Blueprint $table) {
            $drop = [];
            if (Schema::hasColumn('wa-web-templates', 'status')) {
                $drop[] = 'status';
            }
            if (Schema::hasColumn('wa-web-templates', 'meta')) {
                $drop[] = 'meta';
            }
            if ($drop !== []) {
                $table->dropColumn($drop);
            }
        });
    }
};
