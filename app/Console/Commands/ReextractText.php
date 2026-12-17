<?php

namespace App\Console\Commands;

use App\Models\Document;
use App\Services\Documents\DocumentStore;
use App\Services\Documents\TextExtractor;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Reads again the text of uploaded files that have none, after the extractor
 * learned a new format. The text is derived from the file, so it is filled in
 * place: no new version, the file did not change.
 */
#[Signature('mizarel:reextract {--all : rilegge anche i file che hanno già un testo}')]
#[Description('Estrae di nuovo il testo dei file caricati che non ne hanno')]
class ReextractText extends Command
{
    public function handle(TextExtractor $extractor): int
    {
        $disk = Storage::disk(DocumentStore::DISK);
        $done = 0;

        Document::query()
            ->where('kind', 'file')
            ->when(! $this->option('all'), fn ($q) => $q->where('body', ''))
            ->each(function (Document $document) use ($extractor, $disk, &$done) {
                if (! $document->file_path || ! $disk->exists($document->file_path)) {
                    $this->warn("{$document->id}: file mancante");

                    return;
                }

                ['text' => $text, 'extracted' => $extracted] = $extractor->extract($disk->path($document->file_path), $document->file_name);

                if ($extracted && $text !== $document->body) {
                    $document->timestamps = false;
                    $document->forceFill(['body' => $text])->saveQuietly();
                    $done++;
                    $this->line("Testo estratto: {$document->file_name}");
                }
            });

        $this->info("Documenti aggiornati: {$done}.");

        return self::SUCCESS;
    }
}
