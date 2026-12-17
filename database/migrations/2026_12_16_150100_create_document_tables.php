<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Documents: longer texts than a memory entry (analyses, specs, handovers),
 * either written in Markdown or uploaded as a file (PDF, Word, text).
 *
 * `documents` holds the current version; every change moves the one before to
 * `document_versions`, like memory entries do. For an uploaded file `body` is
 * the text extracted from it, so agents can search and read it; the file
 * itself stays on the local disk (`file_path`).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('scope_id')->constrained()->restrictOnDelete();
            $table->string('slug', 80);
            $table->string('title', 200);
            $table->string('description', 300);
            $table->string('kind', 10); // text | file
            $table->longText('body');
            $table->string('file_path', 300)->nullable();
            $table->string('file_name', 200)->nullable();
            $table->string('mime', 120)->nullable();
            $table->unsignedBigInteger('size')->nullable();
            $table->char('sha256', 64)->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->string('note', 300)->nullable();
            $table->string('author', 200);
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->timestamp('archived_at')->nullable()->index();

            $table->unique(['scope_id', 'slug']);
        });

        Schema::create('document_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('document_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->string('title', 200);
            $table->string('description', 300);
            $table->string('kind', 10);
            $table->longText('body');
            $table->string('file_path', 300)->nullable();
            $table->string('file_name', 200)->nullable();
            $table->string('mime', 120)->nullable();
            $table->unsignedBigInteger('size')->nullable();
            $table->char('sha256', 64)->nullable();
            $table->string('note', 300)->nullable();
            $table->string('author', 200);
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('written_at')->nullable();
            $table->timestamp('replaced_at')->nullable();
            $table->string('replaced_by', 200);
            $table->string('event', 20);

            $table->index(['document_id', 'version']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_versions');
        Schema::dropIfExists('documents');
    }
};
