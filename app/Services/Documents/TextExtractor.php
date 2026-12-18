<?php

namespace App\Services\Documents;

use Smalot\PdfParser\Parser;
use Throwable;
use ZipArchive;

/**
 * Turns an uploaded file into plain text, so agents can search and read it.
 *
 * PDF with smalot/pdfparser (pure PHP: nothing to install on the server), Word
 * (.docx) and OpenDocument text (.odt) as Markdown (WordToMarkdown: headings,
 * lists, tables and links survive), text formats as they are. Anything else is kept as a file without text: it can still be
 * downloaded from the page, and the agents are told so.
 */
class TextExtractor
{
    public const TEXT_EXTENSIONS = ['md', 'markdown', 'txt', 'csv', 'tsv', 'json', 'xml', 'yml', 'yaml', 'toml', 'sql', 'log', 'html', 'htm', 'php', 'js', 'ts', 'vue', 'css', 'sh', 'env', 'ini', 'conf', 'map', 'nginx'];

    /** @return array{text: string, extracted: bool} */
    public function extract(string $path, string $fileName): array
    {
        $extension = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));

        try {
            $text = match (true) {
                $extension === 'pdf' => $this->pdf($path),
                $extension === 'docx' => (new WordToMarkdown)->docx($path) ?? $this->zippedXml($path, 'word/document.xml', 'w:p'),
                $extension === 'odt' => (new WordToMarkdown)->odt($path) ?? $this->zippedXml($path, 'content.xml', 'text:p'),
                in_array($extension, self::TEXT_EXTENSIONS, true) => $this->plain($path),
                default => null,
            };
        } catch (Throwable) {
            $text = null;
        }

        if ($text === null || trim($text) === '') {
            return ['text' => '', 'extracted' => false];
        }

        return ['text' => $this->tidy($text), 'extracted' => true];
    }

    private function pdf(string $path): string
    {
        return (new Parser)->parseFile($path)->getText();
    }

    /** Paragraph ends become new lines, then the tags go. */
    private function zippedXml(string $path, string $entry, string $paragraphTag): ?string
    {
        $zip = new ZipArchive;

        if ($zip->open($path) !== true) {
            return null;
        }

        // At most one byte past the limit is unpacked, whatever size the zip declares.
        $xml = $zip->getFromName($entry, WordToMarkdown::MAX_PART_BYTES + 1);
        $xml = $xml !== false && strlen($xml) <= WordToMarkdown::MAX_PART_BYTES ? $xml : false;
        $zip->close();

        if ($xml === false) {
            return null;
        }

        $xml = str_replace(["</{$paragraphTag}>", '<w:br/>', '<w:tab/>', '<text:line-break/>', '<text:tab/>'], ["\n", "\n", "\t", "\n", "\t"], $xml);

        return html_entity_decode(strip_tags($xml), ENT_QUOTES | ENT_XML1, 'UTF-8');
    }

    private function plain(string $path): ?string
    {
        $content = file_get_contents($path);

        if ($content === false) {
            return null;
        }

        if (! mb_check_encoding($content, 'UTF-8')) {
            $content = mb_convert_encoding($content, 'UTF-8', 'Windows-1252');
        }

        return $content;
    }

    private function tidy(string $text): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $text = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $text) ?? $text;
        $text = preg_replace("/[ \t]+\n/", "\n", $text) ?? $text;

        return trim(preg_replace("/\n{3,}/", "\n\n", $text) ?? $text);
    }
}
