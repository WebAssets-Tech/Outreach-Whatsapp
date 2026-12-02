<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $columns = array_values(array_filter(
            ['purchase_code', 'envato_username'],
            fn (string $column) => Schema::hasColumn('installed_addons', $column)
        ));

        if ($columns !== []) {
            Schema::table('installed_addons', function (Blueprint $table) use ($columns) {
                $table->dropColumn($columns);
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('installed_addons', function (Blueprint $table) {
            if (!Schema::hasColumn('installed_addons', 'purchase_code')) {
                $table->string('purchase_code')->nullable();
            }
            if (!Schema::hasColumn('installed_addons', 'envato_username')) {
                $table->string('envato_username')->nullable();
            }
        });
    }
};
