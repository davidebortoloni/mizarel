<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Something to do in a project (see TaskStore), addressed as `KEY-number`.
 *
 * Assigned to one person: their agent works for them. Tasks are archived, not
 * deleted, and every change stays in `task_events`.
 */
class Task extends Model
{
    /** The columns of the board, in order. */
    public const STATUSES = ['backlog', 'todo', 'doing', 'review', 'done'];

    protected $fillable = [
        'project_id',
        'number',
        'title',
        'description',
        'status',
        'position',
        'assignee_id',
        'version',
        'author',
        'author_id',
        'done_at',
        'archived_at',
    ];

    /** The same defaults as the table, so a task just made has them before it is reloaded. */
    protected $attributes = ['version' => 1, 'position' => 0, 'description' => ''];

    protected function casts(): array
    {
        return [
            'project_id' => 'integer',
            'number' => 'integer',
            'position' => 'integer',
            'assignee_id' => 'integer',
            'version' => 'integer',
            'done_at' => 'datetime',
            'archived_at' => 'datetime',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_id');
    }

    /** What happened to it, oldest first. */
    public function events(): HasMany
    {
        return $this->hasMany(TaskEvent::class)->orderBy('id');
    }

    public function scopeActive(Builder $query): void
    {
        $query->whereNull('tasks.archived_at');
    }

    /** `KEY-number`, the way people and agents refer to a task. */
    public function address(): string
    {
        return $this->project->key.'-'.$this->number;
    }
}
