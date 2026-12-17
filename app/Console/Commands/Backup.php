<?php

namespace App\Console\Commands;

use App\Services\Documents\DocumentStore;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Throwable;
use ZipArchive;

/**
 * The nightly copy of Mizarel: one zip with `database.sqlite` (a consistent
 * copy made with VACUUM INTO while the app keeps running) and `files/` (the
 * uploaded documents), uploaded to the `backups` disk, a private folder of an
 * S3-compatible storage. The oldest copies beyond --keep are deleted.
 *
 * To restore: download a zip, put `database.sqlite` where DB_DATABASE points
 * and the content of `files/` in MIZAREL_FILES_ROOT, owned by the web user.
 */
#[Signature('mizarel:backup {--keep=30 : quante copie tenere}')]
#[Description('Copia database e documenti di Mizarel nello storage dei backup (S3)')]
class Backup extends Command
{
    public function handle(): int
    {
        if (DB::connection()->getDriverName() !== 'sqlite') {
            $this->error('Il backup sa copiare solo un database SQLite.');

            return self::FAILURE;
        }

        $work = sys_get_temp_dir().'/mizarel-backup-'.bin2hex(random_bytes(4));
        mkdir($work, 0700);
        $database = "{$work}/database.sqlite";
        $zipPath = "{$work}/backup.zip";
        $name = 'mizarel-'.now()->format('Y-m-d-His').'.zip';

        try {
            DB::statement('VACUUM INTO ?', [$database]);

            $zip = new ZipArchive;
            $zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
            $zip->addFile($database, 'database.sqlite');
            $files = $this->addDocuments($zip);
            $zip->close();

            $stream = fopen($zipPath, 'rb');
            Storage::disk('backups')->writeStream($name, $stream);
            is_resource($stream) && fclose($stream);

            $size = number_format(filesize($zipPath) / 1024 / 1024, 1, ',', '.');
            $removed = $this->prune(max(1, (int) $this->option('keep')));

            $this->info("Backup {$name}: {$size} MB, database e {$files} file di documenti. Copie vecchie tolte: {$removed}.");

            return self::SUCCESS;
        } catch (Throwable $e) {
            $this->error('Backup non riuscito: '.$e->getMessage());
            report($e);

            return self::FAILURE;
        } finally {
            foreach ([$database, $zipPath] as $path) {
                is_file($path) && unlink($path);
            }
            is_dir($work) && rmdir($work);
        }
    }

    /** Every file under the documents folder of the local disk, as `files/documents/…`. */
    private function addDocuments(ZipArchive $zip): int
    {
        $root = rtrim(Storage::disk(DocumentStore::DISK)->path(''), '/');
        $documents = "{$root}/documents";

        if (! is_dir($documents)) {
            return 0;
        }

        $count = 0;

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($documents, RecursiveDirectoryIterator::SKIP_DOTS)) as $file) {
            if ($file->isFile()) {
                $zip->addFile($file->getPathname(), 'files/'.ltrim(substr($file->getPathname(), strlen($root)), '/'));
                $count++;
            }
        }

        return $count;
    }

    /** Keeps the newest $keep backups (the names sort by date). */
    private function prune(int $keep): int
    {
        $disk = Storage::disk('backups');
        $backups = collect($disk->files())
            ->filter(fn (string $path) => preg_match('/^mizarel-\d{4}-\d{2}-\d{2}-\d{6}\.zip$/', basename($path)) === 1)
            ->sort()
            ->values();

        $old = $backups->slice(0, max(0, $backups->count() - $keep));
        $old->each(fn (string $path) => $disk->delete($path));

        return $old->count();
    }
}
