<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Documents mirrored from the team's repositories (RepositoryDocs): where they
 * come from, when the file last changed there, and what kind of document it is
 * (analysis, guide, report), so an agent does not take a proposal for a fact.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('documents', function (Blueprint $table) {
            $table->string('repo', 60)->nullable()->after('kind');
            $table->string('repo_path', 400)->nullable()->after('repo');
            $table->string('repo_branch', 60)->nullable()->after('repo_path');
            $table->string('repo_blob', 40)->nullable()->after('repo_branch');
            $table->timestamp('repo_updated_at')->nullable()->after('repo_blob');
            $table->string('nature', 20)->nullable()->after('repo_updated_at');
            $table->boolean('nature_locked')->default(false)->after('nature');
            $table->unique(['repo', 'repo_path']);
        });
    }

    public function down(): void
    {
        Schema::table('documents', function (Blueprint $table) {
            $table->dropUnique(['repo', 'repo_path']);
            $table->dropColumn(['repo', 'repo_path', 'repo_branch', 'repo_blob', 'repo_updated_at', 'nature', 'nature_locked']);
        });
    }
};
