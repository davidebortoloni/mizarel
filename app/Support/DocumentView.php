<?php

namespace App\Support;

use App\Models\Document;

/**
 * How the page shows an uploaded file. The agents always read the text in
 * `body`; this only decides what people see next to it.
 *
 * - table: CSV and TSV, a page of rows at a time (CsvTable)
 * - markdown: Markdown files and Word/OpenDocument (extracted as Markdown), rendered
 * - pdf: the PDF itself, in the browser viewer
 * - image: the picture
 * - code: source and configuration, with colors and line numbers
 * - text: plain text with line numbers
 * - null: nothing to show but the notice that there is no text
 */
class DocumentView
{
    public const IMAGES = ['png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'gif' => 'image/gif', 'webp' => 'image/webp'];

    public const MARKDOWN = ['md', 'markdown', 'docx', 'odt'];

    /** extension => highlight.js language ("conf" is guessed between nginx and ini in the page) */
    public const CODE = [
        'json' => 'json', 'map' => 'conf', // .map files are often nginx maps
        'yml' => 'yaml', 'yaml' => 'yaml',
        'toml' => 'ini', 'ini' => 'ini', 'env' => 'ini',
        'conf' => 'conf', 'nginx' => 'nginx',
        'sql' => 'sql',
        'php' => 'php',
        'js' => 'javascript', 'ts' => 'typescript',
        'vue' => 'xml', 'html' => 'xml', 'htm' => 'xml', 'xml' => 'xml',
        'css' => 'css',
        'sh' => 'bash',
    ];

    /** Rendering a long file as Markdown is not worth it: past this the text view does. */
    private const MARKDOWN_LIMIT = 400_000;

    public static function extension(Document $document): string
    {
        return strtolower(pathinfo((string) $document->file_name, PATHINFO_EXTENSION));
    }

    public static function of(Document $document): ?string
    {
        if ($document->kind !== 'file') {
            return null;
        }

        $extension = self::extension($document);
        $hasText = trim((string) $document->body) !== '';

        return match (true) {
            $extension === 'pdf' => 'pdf',
            isset(self::IMAGES[$extension]) => 'image',
            ! $hasText => null,
            CsvTable::supports($document) => 'table',
            in_array($extension, self::MARKDOWN, true) && strlen($document->body) <= self::MARKDOWN_LIMIT => 'markdown',
            isset(self::CODE[$extension]) => 'code',
            default => 'text',
        };
    }

    public static function language(Document $document): ?string
    {
        return self::CODE[self::extension($document)] ?? null;
    }

    /** The files the browser can show by itself, served inline by the page. */
    public static function inlineMime(Document $document): ?string
    {
        $extension = self::extension($document);

        return $extension === 'pdf' ? 'application/pdf' : (self::IMAGES[$extension] ?? null);
    }
}
