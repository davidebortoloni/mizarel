<?php

namespace App\Support;

use App\Models\Document;

/**
 * Reads the text of an uploaded CSV or TSV as a table, for the document page.
 *
 * The agents keep reading the plain text: this is only how people see it. The
 * separator is guessed from the first line, the first row is the header, and
 * the rows are served a page at a time, filtered over the whole file.
 */
class CsvTable
{
    public const EXTENSIONS = ['csv', 'tsv'];

    public const PER_PAGE = 200;

    private const DELIMITERS = [';', ',', "\t", '|'];

    public static function supports(Document $document): bool
    {
        return $document->kind === 'file'
            && in_array(strtolower(pathinfo((string) $document->file_name, PATHINFO_EXTENSION)), self::EXTENSIONS, true)
            && trim((string) $document->body) !== '';
    }

    /**
     * One page of rows, with the original row number of each (1 is the first row after the header).
     *
     * @return array{header: list<string>, rows: list<array{n: int, cells: list<string>}>, total: int, matched: int, page: int, pages: int, perPage: int, delimiter: string}
     */
    public static function page(Document $document, string $filter = '', int $page = 1, int $perPage = self::PER_PAGE): array
    {
        $extension = strtolower(pathinfo((string) $document->file_name, PATHINFO_EXTENSION));
        $text = self::withoutBom((string) $document->body);
        $delimiter = $extension === 'tsv' ? "\t" : self::delimiter($text);

        $rows = self::parse($text, $delimiter);
        $header = array_shift($rows) ?? [];
        $total = count($rows);

        $words = self::words($filter);
        $numbered = [];

        foreach ($rows as $index => $cells) {
            if ($words === [] || self::matches($cells, $words)) {
                $numbered[] = ['n' => $index + 1, 'cells' => $cells];
            }
        }

        $matched = count($numbered);
        $pages = max(1, (int) ceil($matched / $perPage));
        $page = min(max(1, $page), $pages);

        return [
            'header' => $header,
            'rows' => array_slice($numbered, ($page - 1) * $perPage, $perPage),
            'total' => $total,
            'matched' => $matched,
            'page' => $page,
            'pages' => $pages,
            'perPage' => $perPage,
            'delimiter' => $delimiter,
        ];
    }

    /** The separator that splits the first line into the most columns (quoted text aside). */
    public static function delimiter(string $text): string
    {
        $firstLine = strtok($text, "\r\n") ?: '';
        $unquoted = preg_replace('/"[^"]*"/', '', $firstLine) ?? $firstLine;

        $best = ',';
        $bestCount = 0;

        foreach (self::DELIMITERS as $candidate) {
            $count = substr_count($unquoted, $candidate);

            if ($count > $bestCount) {
                [$best, $bestCount] = [$candidate, $count];
            }
        }

        return $best;
    }

    /**
     * Every row as a list of cells; quoted cells may span lines. Blank lines are skipped.
     *
     * @return list<list<string>>
     */
    public static function parse(string $text, string $delimiter): array
    {
        $stream = fopen('php://temp', 'r+');
        fwrite($stream, $text);
        rewind($stream);

        $rows = [];

        while (($cells = fgetcsv($stream, null, $delimiter, '"', '')) !== false) {
            if ($cells === [null]) {
                continue;
            }

            $rows[] = array_map(fn ($cell) => (string) $cell, $cells);
        }

        fclose($stream);

        return $rows;
    }

    /** @return list<string> */
    private static function words(string $filter): array
    {
        return array_values(array_filter(preg_split('/\s+/u', mb_strtolower(trim($filter))) ?: [], fn ($word) => $word !== ''));
    }

    /** Every word somewhere in the row, case aside. */
    private static function matches(array $cells, array $words): bool
    {
        $row = mb_strtolower(implode("\u{1F}", $cells));

        foreach ($words as $word) {
            if (! str_contains($row, $word)) {
                return false;
            }
        }

        return true;
    }

    private static function withoutBom(string $text): string
    {
        return str_starts_with($text, "\u{FEFF}") ? substr($text, 3) : $text;
    }
}
