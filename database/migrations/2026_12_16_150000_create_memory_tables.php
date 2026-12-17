<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The shared memory of the development team: one entry per fact, grouped in
 * scopes (a shared one plus one per project), with a version that guards
 * against two writers overwriting each other and every previous version kept.
 *
 * An entry is addressed as `scope/name` (e.g. `backend/commit-con-id-ticket`):
 * the name is unique inside its scope.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('scopes', function (Blueprint $table) {
            $table->id();
            $table->string('key', 40)->unique();
            $table->string('name', 120);
            $table->string('description', 300)->default('');
            $table->unsignedSmallInteger('position')->default(100);
            $table->timestamps();
        });

        Schema::create('memory_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('scope_id')->constrained()->restrictOnDelete();
            $table->string('name', 80);
            $table->string('type', 20)->index();
            $table->string('description', 300);
            $table->longText('body');
            $table->boolean('always')->default(false);
            $table->unsignedSmallInteger('position')->default(100);
            $table->unsignedInteger('version')->default(1);
            $table->string('author', 200);
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->timestamp('archived_at')->nullable()->index();

            $table->unique(['scope_id', 'name']);
        });

        Schema::create('memory_entry_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('memory_entry_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->foreignId('scope_id')->constrained()->restrictOnDelete();
            $table->string('name', 80);
            $table->string('type', 20);
            $table->string('description', 300);
            $table->longText('body');
            $table->boolean('always')->default(false);
            $table->string('author', 200);
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            // When this version was written, and when and by whom it was replaced.
            $table->timestamp('written_at')->nullable();
            $table->timestamp('replaced_at')->nullable();
            $table->string('replaced_by', 200);
            $table->string('event', 20);

            $table->index(['memory_entry_id', 'version']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('memory_entry_versions');
        Schema::dropIfExists('memory_entries');
        Schema::dropIfExists('scopes');
    }
};
