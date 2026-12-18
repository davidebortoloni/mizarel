<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The work of the team: projects, and their tasks on a board.
 *
 * A project is not a scope: it ends and is archived, while what the team learned
 * stays in the scope it points to. Several projects can share one scope.
 *
 * A task is addressed as `KEY-number` (`WEB-12`), numbered inside its project.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('projects', function (Blueprint $table) {
            $table->id();
            $table->string('key', 10)->unique();
            $table->string('name', 120);
            $table->string('description', 300)->default('');
            $table->foreignId('scope_id')->constrained()->restrictOnDelete();
            // The number of the last task: numbers are never used twice.
            $table->unsignedInteger('last_number')->default(0);
            $table->timestamps();
            $table->timestamp('archived_at')->nullable()->index();
        });

        Schema::create('tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('number');
            $table->string('title', 200);
            $table->longText('description');
            $table->string('status', 20);
            // The place in its column: the order is the priority.
            $table->unsignedInteger('position')->default(0);
            $table->foreignId('assignee_id')->nullable()->constrained('users')->nullOnDelete();
            // Counts the changes to title and description only: moving a task never invalidates what someone read.
            $table->unsignedInteger('version')->default(1);
            $table->string('author', 200);
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->timestamp('done_at')->nullable();
            $table->timestamp('archived_at')->nullable()->index();

            $table->unique(['project_id', 'number']);
            $table->index(['project_id', 'status', 'position']);
            $table->index(['assignee_id', 'status']);
        });

        // Everything that happened to a task, in order: the notes people and agents leave, and every change.
        Schema::create('task_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('task_id')->constrained()->cascadeOnDelete();
            $table->string('event', 20);
            // The text of a note.
            $table->longText('body')->nullable();
            // What changed, field => [before, after].
            $table->json('changes')->nullable();
            $table->string('author', 200);
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->index();

            $table->index(['task_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('task_events');
        Schema::dropIfExists('tasks');
        Schema::dropIfExists('projects');
    }
};
