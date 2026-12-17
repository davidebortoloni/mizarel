<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A previous version of a document, saved before every change. */
class DocumentVersion extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'document_id',
        'version',
        'title',
        'description',
        'kind',
        'body',
        'file_path',
        'file_name',
        'mime',
        'size',
        'sha256',
        'note',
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
            'version' => 'integer',
            'size' => 'integer',
            'written_at' => 'datetime',
            'replaced_at' => 'datetime',
        ];
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }
}
