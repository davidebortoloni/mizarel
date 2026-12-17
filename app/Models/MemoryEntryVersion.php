<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A previous version of a memory entry, saved before every change. */
class MemoryEntryVersion extends Model
{
    public const EVENTS = ['update', 'append', 'archive', 'restore'];

    public $timestamps = false;

    protected $fillable = [
        'memory_entry_id',
        'version',
        'scope_id',
        'name',
        'type',
        'description',
        'body',
        'always',
        'author',
        'author_id',
        'written_at',
        'replaced_at',
        'replaced_by',
        'event',
    ];

    protected function casts(): array
    {
        return [
            'always' => 'boolean',
            'version' => 'integer',
            'written_at' => 'datetime',
            'replaced_at' => 'datetime',
        ];
    }

    public function entry(): BelongsTo
    {
        return $this->belongsTo(MemoryEntry::class, 'memory_entry_id');
    }

    public function scope(): BelongsTo
    {
        return $this->belongsTo(Scope::class);
    }
}
