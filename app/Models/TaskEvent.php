<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One line of the story of a task: a note (`body`), or a change (`changes`,
 * field => [before, after]) with who made it.
 */
class TaskEvent extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['task_id', 'event', 'body', 'changes', 'author', 'author_id'];

    protected function casts(): array
    {
        return ['task_id' => 'integer', 'changes' => 'array', 'created_at' => 'datetime'];
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }
}
