<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Related external URLs (`[{"title": …, "url": …}]`) for databases created
 * before the column existed.
 *
 * Guarded, so it is a no-op where the column already exists (a create migration regenerated
 * from a database that has it). Core migrations are not auto-loaded: run it with
 * `php artisan migrate --force --path=laracms/core/src/common/Database/Migrations/2026_12_12_120000_add_related_urls_to_lara_object_related_table.php`.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('lara_object_related', 'related_urls')) {
            return;
        }

        Schema::table('lara_object_related', function (Blueprint $table) {
            $table->json('related_urls')->nullable()->after('related_entities');
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('lara_object_related', 'related_urls')) {
            return;
        }

        Schema::table('lara_object_related', function (Blueprint $table) {
            $table->dropColumn('related_urls');
        });
    }
};
