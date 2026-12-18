<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A group of entries and documents: the shared one (`general`), a project, or
 * a sub-scope of a project (one level only: `platform` → `importer`). A parent
 * holds what is true for all its sub-scopes, and its lists show theirs too.
 */
class Scope extends Model
{
    public const SHARED = 'general';

    protected $fillable = ['parent_id', 'key', 'name', 'description', 'position'];

    protected function casts(): array
    {
        return ['position' => 'integer', 'parent_id' => 'integer'];
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(Scope::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(Scope::class, 'parent_id');
    }

    public function entries(): HasMany
    {
        return $this->hasMany(MemoryEntry::class);
    }

    public function documents(): HasMany
    {
        return $this->hasMany(Document::class);
    }

    public function projects(): HasMany
    {
        return $this->hasMany(Project::class);
    }

    /** This scope and its sub-scopes: what a list filtered on it shows. */
    public function withChildrenIds(): array
    {
        return [$this->id, ...Scope::query()->where('parent_id', $this->id)->pluck('id')->all()];
    }

    /**
     * All the scopes as a tree: the top ones by position, each followed by
     * its sub-scopes by position.
     *
     * @return Collection<int, Scope>
     */
    public static function tree(): Collection
    {
        $all = static::query()->orderBy('position')->orderBy('key')->get();
        $children = $all->whereNotNull('parent_id')->groupBy('parent_id');

        return new Collection($all->whereNull('parent_id')
            ->flatMap(fn (Scope $top) => [$top, ...($children[$top->id] ?? [])])
            ->values()
            ->all());
    }
}
