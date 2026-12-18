<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A piece of work with a beginning and an end, and a board of tasks (see
 * ProjectStore). It points to the scope whose memory it uses: the project is
 * archived when it ends, the scope keeps what the team learned.
 */
class Project extends Model
{
    protected $fillable = ['key', 'name', 'description', 'scope_id', 'last_number', 'archived_at'];

    protected $attributes = ['last_number' => 0];

    protected function casts(): array
    {
        return ['scope_id' => 'integer', 'last_number' => 'integer', 'archived_at' => 'datetime'];
    }

    public function scope(): BelongsTo
    {
        return $this->belongsTo(Scope::class);
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }

    public function scopeActive(Builder $query): void
    {
        $query->whereNull('archived_at');
    }
}
