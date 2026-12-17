<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * When someone last confirmed that an entry is still true without changing it
 * («Ancora valida» in «Da rivedere»). Not a version: the text did not change.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('memory_entries', function (Blueprint $table) {
            $table->timestamp('reviewed_at')->nullable();
            $table->string('reviewed_by', 200)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('memory_entries', function (Blueprint $table) {
            $table->dropColumn(['reviewed_at', 'reviewed_by']);
        });
    }
};
