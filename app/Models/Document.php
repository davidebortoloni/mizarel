<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A document of a scope, addressed as `scope/slug` (see DocumentStore).
 *
 * `kind` is `text` for a Markdown document written in Mizarel, `file` for an
 * uploaded file, whose extracted text is in `body`.
 */
class Document extends Model
{
    public const KINDS = ['text', 'file'];

    /** What a document mirrored from a repository is: it decides the warning the agents read with it. */
    public const NATURES = ['analysis', 'guide', 'report'];

    protected $fillable = [
        'scope_id',
        'slug',
        'title',
        'description',
        'kind',
        'body',
        'file_path',
        'file_name',
        'mime',
        'size',
        'sha256',
        'version',
        'note',
        'author',
        'author_id',
        'archived_at',
        'repo',
        'repo_path',
        'repo_branch',
        'repo_blob',
        'repo_updated_at',
        'nature',
        'nature_locked',
    ];

    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'size' => 'integer',
            'scope_id' => 'integer',
            'archived_at' => 'datetime',
            'repo_updated_at' => 'datetime',
            'nature_locked' => 'boolean',
        ];
    }

    public function scope(): BelongsTo
    {
        return $this->belongsTo(Scope::class);
    }

    /** Mirrored from a repository: it is changed there, never in Mizarel. */
    public function fromRepository(): bool
    {
        return $this->repo !== null;
    }

    /** The page of the file on the web (mizarel.repository_docs.file_url), on the branch it is read from. */
    public function repoUrl(): ?string
    {
        if (! $this->fromRepository()) {
            return null;
        }

        $template = (string) config('mizarel.repository_docs.file_url');

        if ($template === '') {
            return null;
        }

        $path = implode('/', array_map('rawurlencode', explode('/', (string) $this->repo_path)));

        return strtr($template, [
            '{repo}' => rawurlencode((string) $this->repo),
            '{branch}' => rawurlencode((string) $this->repo_branch),
            '{path}' => $path,
        ]);
    }

    public function versions(): HasMany
    {
        return $this->hasMany(DocumentVersion::class)->orderByDesc('version');
    }

    public function scopeActive(Builder $query): void
    {
        $query->whereNull('archived_at');
    }

    public function address(): string
    {
        return $this->scope->key.'/'.$this->slug;
    }
}
