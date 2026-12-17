<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One fact of the shared memory (see MemoryStore), addressed as `scope/name`.
 *
 * Entries are never deleted in the normal flow: they are archived, and every
 * change keeps the previous version in `memory_entry_versions`.
 */
class MemoryEntry extends Model
{
    public const TYPES = ['rule', 'project', 'reference', 'technical', 'user'];

    protected $fillable = [
        'scope_id',
        'name',
        'type',
        'description',
        'body',
        'always',
        'position',
        'version',
        'author',
        'author_id',
        'archived_at',
        'reviewed_at',
        'reviewed_by',
    ];

    protected function casts(): array
    {
        return [
            'always' => 'boolean',
            'position' => 'integer',
            'version' => 'integer',
            'scope_id' => 'integer',
            'archived_at' => 'datetime',
            'reviewed_at' => 'datetime',
        ];
    }

    public function scope(): BelongsTo
    {
        return $this->belongsTo(Scope::class);
    }

    public function authorUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    public function versions(): HasMany
    {
        return $this->hasMany(MemoryEntryVersion::class)->orderByDesc('version');
    }

    public function scopeActive(Builder $query): void
    {
        $query->whereNull('archived_at');
    }

    /** `scope/name`, the way people and agents refer to an entry. */
    public function address(): string
    {
        return $this->scope->key.'/'.$this->name;
    }
}
