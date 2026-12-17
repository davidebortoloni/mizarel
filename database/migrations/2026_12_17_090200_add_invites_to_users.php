<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Invitations instead of temporary passwords: the admin sends a personal link,
 * the person chooses the password. Only the hash of the link is stored.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->char('invite_hash', 64)->nullable()->unique();
            $table->timestamp('invite_expires_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['invite_hash']);
            $table->dropColumn(['invite_hash', 'invite_expires_at']);
        });
    }
};
