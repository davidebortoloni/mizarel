<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sub-scopes, one level deep: `platform` holds what is true for every Platform app,
 * and under it one scope per app (backend, importer, media…). Addresses do not
 * change, because every scope keeps its own unique key.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('scopes', function (Blueprint $table) {
            $table->foreignId('parent_id')->nullable()->after('id')->constrained('scopes')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('scopes', function (Blueprint $table) {
            $table->dropConstrainedForeignId('parent_id');
        });
    }
};
