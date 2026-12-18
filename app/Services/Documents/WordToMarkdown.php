<?php

namespace App\Services\Documents;

use DOMDocument;
use DOMElement;
use DOMNode;
use ZipArchive;

/**
 * Word (.docx) and OpenDocument (.odt) as Markdown: headings, bulleted and
 * numbered lists, bold and italic, links and tables survive, so the page can
 * show the structure and the agents read it too. Returns null when the file
 * cannot be read this way (the extractor then falls back to plain text).
 */
class WordToMarkdown
{
    private const W = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';

    private const R = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    private const TEXT = 'urn:oasis:names:tc:opendocument:xmlns:text:1.0';

    private const TABLE = 'urn:oasis:names:tc:opendocument:xmlns:table:1.0';

    private const STYLE = 'urn:oasis:names:tc:opendocument:xmlns:style:1.0';

    private const FO = 'urn:oasis:names:tc:opendocument:xmlns:xsl-fo-compatible:1.0';

    private const XLINK = 'http://www.w3.org/1999/xlink';

    private const OFFICE = 'urn:oasis:names:tc:opendocument:xmlns:office:1.0';

    /** A part bigger than this once unzipped is not read: a small zip can unpack to gigabytes. */
    public const MAX_PART_BYTES = 20 * 1024 * 1024;

    /** @var array<string, int> docx style id => heading level */
    private array $headingStyles = [];

    /** @var array<string, array<int, string>> docx numId => level => numFmt */
    private array $numbering = [];

    /** @var array<string, string> docx relationship id => link target */
    private array $links = [];

    /** @var array<string, array{bold: bool, italic: bool}> odt style name => text properties */
    private array $odtStyles = [];

    /** @var array<string, array<int, string>> odt list style name => level => number|bullet */
    private array $odtLists = [];

    // ---------------------------------------------------------------- docx

    public function docx(string $path): ?string
    {
        $parts = $this->read($path, ['word/document.xml', 'word/styles.xml', 'word/numbering.xml', 'word/_rels/document.xml.rels']);
        $document = $this->dom($parts['word/document.xml'] ?? null);

        if (! $document) {
            return null;
        }

        $this->docxStyles($this->dom($parts['word/styles.xml'] ?? null));
        $this->docxNumbering($this->dom($parts['word/numbering.xml'] ?? null));
        $this->docxLinks($this->dom($parts['word/_rels/document.xml.rels'] ?? null));

        $body = $document->getElementsByTagNameNS(self::W, 'body')->item(0);

        return $body ? $this->join($this->docxBlocks($body)) : null;
    }

    /** @return list<array{0: string, 1: string}> blocks as [kind, markdown] */
    private function docxBlocks(DOMElement $parent): array
    {
        $blocks = [];

        foreach ($this->children($parent, self::W) as $node) {
            if ($node->localName === 'p' && ($block = $this->docxParagraph($node)) !== null) {
                $blocks[] = $block;
            } elseif ($node->localName === 'tbl' && ($table = $this->docxTable($node)) !== null) {
                $blocks[] = ['block', $table];
            } elseif ($node->localName === 'sdt') {
                foreach ($this->children($node, self::W, 'sdtContent') as $content) {
                    array_push($blocks, ...$this->docxBlocks($content));
                }
            }
        }

        return $blocks;
    }

    /** @return array{0: string, 1: string}|null */
    private function docxParagraph(DOMElement $p): ?array
    {
        $text = trim($this->render($this->docxInline($p)));

        if ($text === '') {
            return null;
        }

        $properties = $this->first($p, self::W, 'pPr');
        $style = $properties ? $this->attr($this->first($properties, self::W, 'pStyle'), self::W, 'val') : null;
        $level = $style !== null ? ($this->headingStyles[$style] ?? null) : null;

        $outline = $properties ? $this->attr($this->first($properties, self::W, 'outlineLvl'), self::W, 'val') : null;
        if ($level === null && $outline !== null && (int) $outline < 6) {
            $level = (int) $outline + 1;
        }

        if ($level !== null) {
            return ['block', str_repeat('#', min($level, 6)).' '.$this->oneLine($text)];
        }

        $numbering = $properties ? $this->first($properties, self::W, 'numPr') : null;
        $numId = $numbering ? $this->attr($this->first($numbering, self::W, 'numId'), self::W, 'val') : null;

        if ($numId !== null && $numId !== '0') {
            $depth = (int) ($this->attr($this->first($numbering, self::W, 'ilvl'), self::W, 'val') ?? 0);
            $format = $this->numbering[$numId][$depth] ?? 'bullet';
            $marker = in_array($format, ['bullet', 'none'], true) ? '-' : '1.';

            return ['list', str_repeat('    ', $depth).$marker.' '.$this->oneLine($text)];
        }

        return ['block', $text];
    }

    /** @return list<array{text: string, bold: bool, italic: bool, url: ?string}> */
    private function docxInline(DOMNode $node, ?string $url = null): array
    {
        $segments = [];

        foreach ($node->childNodes as $child) {
            if (! $child instanceof DOMElement || $child->namespaceURI !== self::W) {
                continue;
            }

            switch ($child->localName) {
                case 'r':
                    $properties = $this->first($child, self::W, 'rPr');
                    $bold = $this->on($properties, 'b');
                    $italic = $this->on($properties, 'i');

                    foreach ($child->childNodes as $item) {
                        if (! $item instanceof DOMElement) {
                            continue;
                        }

                        $text = match ($item->localName) {
                            't' => $item->textContent,
                            'tab' => "\t",
                            'br', 'cr' => $this->attr($item, self::W, 'type') === 'page' ? '' : "\n",
                            'noBreakHyphen' => '-',
                            default => '',
                        };

                        if ($text !== '') {
                            $segments[] = ['text' => $text, 'bold' => $bold, 'italic' => $italic, 'url' => $url];
                        }
                    }
                    break;

                case 'hyperlink':
                    $id = $child->getAttributeNS(self::R, 'id');
                    $target = $id !== '' ? ($this->links[$id] ?? null) : null;
                    array_push($segments, ...$this->docxInline($child, $target ?? $url));
                    break;

                case 'ins': case 'smartTag': case 'fldSimple': case 'customXml':
                    array_push($segments, ...$this->docxInline($child, $url));
                    break;

                case 'sdt':
                    foreach ($this->children($child, self::W, 'sdtContent') as $content) {
                        array_push($segments, ...$this->docxInline($content, $url));
                    }
                    break;
            }
        }

        return $segments;
    }

    private function docxTable(DOMElement $table): ?string
    {
        $rows = [];

        foreach ($this->children($table, self::W, 'tr') as $tr) {
            $cells = [];

            foreach ($this->children($tr, self::W, 'tc') as $tc) {
                $texts = [];
                foreach ($tc->getElementsByTagNameNS(self::W, 'p') as $p) {
                    $text = trim($this->render($this->docxInline($p)));
                    if ($text !== '') {
                        $texts[] = $text;
                    }
                }
                $cells[] = implode(' ', $texts);
            }

            $rows[] = $cells;
        }

        return $this->table($rows);
    }

    private function docxStyles(?DOMDocument $styles): void
    {
        if (! $styles) {
            return;
        }

        foreach ($styles->getElementsByTagNameNS(self::W, 'style') as $style) {
            $id = $style->getAttributeNS(self::W, 'styleId');
            $name = strtolower((string) $this->attr($this->first($style, self::W, 'name'), self::W, 'val'));
            $properties = $this->first($style, self::W, 'pPr');
            $outline = $properties ? $this->attr($this->first($properties, self::W, 'outlineLvl'), self::W, 'val') : null;

            if (preg_match('/^heading\s*([1-6])$/', $name, $m)) {
                $this->headingStyles[$id] = (int) $m[1];
            } elseif ($name === 'title') {
                $this->headingStyles[$id] = 1;
            } elseif ($outline !== null && (int) $outline < 6) {
                $this->headingStyles[$id] = (int) $outline + 1;
            }
        }
    }

    private function docxNumbering(?DOMDocument $numbering): void
    {
        if (! $numbering) {
            return;
        }

        $abstract = [];
        foreach ($numbering->getElementsByTagNameNS(self::W, 'abstractNum') as $definition) {
            foreach ($this->children($definition, self::W, 'lvl') as $level) {
                $abstract[$definition->getAttributeNS(self::W, 'abstractNumId')][(int) $level->getAttributeNS(self::W, 'ilvl')]
                    = (string) $this->attr($this->first($level, self::W, 'numFmt'), self::W, 'val');
            }
        }

        foreach ($numbering->getElementsByTagNameNS(self::W, 'num') as $num) {
            $abstractId = $this->attr($this->first($num, self::W, 'abstractNumId'), self::W, 'val');
            $this->numbering[$num->getAttributeNS(self::W, 'numId')] = $abstract[$abstractId] ?? [];
        }
    }

    private function docxLinks(?DOMDocument $relations): void
    {
        if (! $relations) {
            return;
        }

        foreach ($relations->getElementsByTagName('Relationship') as $relation) {
            if (str_ends_with($relation->getAttribute('Type'), '/hyperlink')) {
                $this->links[$relation->getAttribute('Id')] = $relation->getAttribute('Target');
            }
        }
    }

    /** A run property like <w:b/>: on unless its value says off. */
    private function on(?DOMElement $properties, string $name): bool
    {
        $element = $properties ? $this->first($properties, self::W, $name) : null;

        return $element !== null && ! in_array($this->attr($element, self::W, 'val'), ['0', 'false', 'off'], true);
    }

    // ----------------------------------------------------------------- odt

    public function odt(string $path): ?string
    {
        $parts = $this->read($path, ['content.xml', 'styles.xml']);
        $content = $this->dom($parts['content.xml'] ?? null);

        if (! $content) {
            return null;
        }

        foreach ([$this->dom($parts['styles.xml'] ?? null), $content] as $document) {
            if ($document) {
                $this->odtStyles($document);
            }
        }

        $text = $content->getElementsByTagNameNS(self::OFFICE, 'text')->item(0);

        return $text ? $this->join($this->odtBlocks($text)) : null;
    }

    /** @return list<array{0: string, 1: string}> */
    private function odtBlocks(DOMElement $parent): array
    {
        $blocks = [];

        foreach ($parent->childNodes as $node) {
            if (! $node instanceof DOMElement) {
                continue;
            }

            if ($node->namespaceURI === self::TEXT && $node->localName === 'h') {
                $text = $this->oneLine(trim($this->render($this->odtInline($node))));
                if ($text !== '') {
                    $level = max(1, min(6, (int) ($node->getAttributeNS(self::TEXT, 'outline-level') ?: 1)));
                    $blocks[] = ['block', str_repeat('#', $level).' '.$text];
                }
            } elseif ($node->namespaceURI === self::TEXT && $node->localName === 'p') {
                $text = trim($this->render($this->odtInline($node)));
                if ($text !== '') {
                    $blocks[] = ['block', $text];
                }
            } elseif ($node->namespaceURI === self::TEXT && $node->localName === 'list') {
                array_push($blocks, ...$this->odtList($node, 0, $node->getAttributeNS(self::TEXT, 'style-name')));
            } elseif ($node->namespaceURI === self::TABLE && $node->localName === 'table') {
                if (($table = $this->odtTable($node)) !== null) {
                    $blocks[] = ['block', $table];
                }
            } elseif ($node->namespaceURI === self::TEXT && $node->localName === 'section') {
                array_push($blocks, ...$this->odtBlocks($node));
            }
        }

        return $blocks;
    }

    /** @return list<array{0: string, 1: string}> */
    private function odtList(DOMElement $list, int $depth, string $style): array
    {
        $blocks = [];
        $format = $this->odtLists[$style][$depth + 1] ?? 'bullet';
        $marker = $format === 'number' ? '1.' : '-';

        foreach ($list->childNodes as $item) {
            if (! $item instanceof DOMElement || $item->namespaceURI !== self::TEXT || ! in_array($item->localName, ['list-item', 'list-header'], true)) {
                continue;
            }

            foreach ($item->childNodes as $node) {
                if (! $node instanceof DOMElement || $node->namespaceURI !== self::TEXT) {
                    continue;
                }

                if (in_array($node->localName, ['p', 'h'], true)) {
                    $text = $this->oneLine(trim($this->render($this->odtInline($node))));
                    if ($text !== '') {
                        $blocks[] = ['list', str_repeat('    ', $depth).$marker.' '.$text];
                    }
                } elseif ($node->localName === 'list') {
                    array_push($blocks, ...$this->odtList($node, $depth + 1, $node->getAttributeNS(self::TEXT, 'style-name') ?: $style));
                }
            }
        }

        return $blocks;
    }

    /** @return list<array{text: string, bold: bool, italic: bool, url: ?string}> */
    private function odtInline(DOMNode $node, bool $bold = false, bool $italic = false, ?string $url = null): array
    {
        if ($node instanceof DOMElement) {
            $style = $this->odtStyles[$node->getAttributeNS(self::TEXT, 'style-name')] ?? null;
            $bold = $bold || ($style['bold'] ?? false);
            $italic = $italic || ($style['italic'] ?? false);
        }

        $segments = [];

        foreach ($node->childNodes as $child) {
            if ($child->nodeType === XML_TEXT_NODE) {
                $segments[] = ['text' => $child->textContent, 'bold' => $bold, 'italic' => $italic, 'url' => $url];

                continue;
            }

            if (! $child instanceof DOMElement || $child->namespaceURI !== self::TEXT) {
                continue;
            }

            $text = match ($child->localName) {
                's' => str_repeat(' ', max(1, (int) ($child->getAttributeNS(self::TEXT, 'c') ?: 1))),
                'tab' => "\t",
                'line-break' => "\n",
                default => null,
            };

            if ($text !== null) {
                $segments[] = ['text' => $text, 'bold' => $bold, 'italic' => $italic, 'url' => $url];
            } elseif ($child->localName === 'a') {
                array_push($segments, ...$this->odtInline($child, $bold, $italic, $child->getAttributeNS(self::XLINK, 'href') ?: $url));
            } elseif (! in_array($child->localName, ['note', 'annotation', 'bookmark', 'bookmark-start', 'bookmark-end', 'soft-page-break'], true)) {
                array_push($segments, ...$this->odtInline($child, $bold, $italic, $url));
            }
        }

        return $segments;
    }

    private function odtTable(DOMElement $table): ?string
    {
        $rows = [];

        foreach ($table->getElementsByTagNameNS(self::TABLE, 'table-row') as $row) {
            $cells = [];

            foreach ($this->children($row, self::TABLE, 'table-cell') as $cell) {
                $texts = [];
                foreach ($cell->getElementsByTagNameNS(self::TEXT, 'p') as $p) {
                    $text = trim($this->render($this->odtInline($p)));
                    if ($text !== '') {
                        $texts[] = $text;
                    }
                }

                $repeat = min(50, max(1, (int) ($cell->getAttributeNS(self::TABLE, 'number-columns-repeated') ?: 1)));
                array_push($cells, ...array_fill(0, $repeat, implode(' ', $texts)));
            }

            $rows[] = $cells;
        }

        return $this->table($rows);
    }

    private function odtStyles(DOMDocument $document): void
    {
        foreach ($document->getElementsByTagNameNS(self::STYLE, 'style') as $style) {
            $properties = $this->first($style, self::STYLE, 'text-properties');
            $this->odtStyles[$style->getAttributeNS(self::STYLE, 'name')] = [
                'bold' => $properties !== null && in_array($properties->getAttributeNS(self::FO, 'font-weight'), ['bold', '600', '700', '800', '900'], true),
                'italic' => $properties !== null && $properties->getAttributeNS(self::FO, 'font-style') === 'italic',
            ];
        }

        foreach ($document->getElementsByTagNameNS(self::TEXT, 'list-style') as $list) {
            $name = $list->getAttributeNS(self::STYLE, 'name');
            foreach ($list->childNodes as $level) {
                if ($level instanceof DOMElement && $level->namespaceURI === self::TEXT) {
                    $this->odtLists[$name][(int) $level->getAttributeNS(self::TEXT, 'level')] = $level->localName === 'list-level-style-number' ? 'number' : 'bullet';
                }
            }
        }
    }

    // -------------------------------------------------------------- shared

    /**
     * Runs with the same formatting are merged, then wrapped in ** and *, with
     * the spaces kept outside the markers (Markdown needs them there).
     *
     * @param  list<array{text: string, bold: bool, italic: bool, url: ?string}>  $segments
     */
    private function render(array $segments): string
    {
        $groups = [];

        foreach ($segments as $segment) {
            $last = array_key_last($groups);

            if ($last !== null && $groups[$last]['bold'] === $segment['bold'] && $groups[$last]['italic'] === $segment['italic'] && $groups[$last]['url'] === $segment['url']) {
                $groups[$last]['text'] .= $segment['text'];
            } else {
                $groups[] = $segment;
            }
        }

        $out = '';

        foreach ($groups as $group) {
            $text = str_replace("\u{A0}", ' ', $group['text']);

            if (trim($text) === '') {
                $out .= $text;

                continue;
            }

            preg_match('/^(\s*)(.*?)(\s*)$/su', $text, $m);
            [$lead, $core, $trail] = [$m[1], $m[2], $m[3]];

            if ($group['bold'] && $group['italic']) {
                $core = "***{$core}***";
            } elseif ($group['bold']) {
                $core = "**{$core}**";
            } elseif ($group['italic']) {
                $core = "*{$core}*";
            }

            if ($group['url'] !== null && preg_match('#^(https?://|mailto:)#i', $group['url'])) {
                $core = "[{$core}]({$group['url']})";
            }

            $out .= $lead.$core.$trail;
        }

        return $out;
    }

    /** @param list<list<string>> $rows */
    private function table(array $rows): ?string
    {
        $rows = array_values(array_filter($rows, fn ($cells) => implode('', $cells) !== ''));

        if ($rows === []) {
            return null;
        }

        // Trailing columns empty in every row (OpenDocument repeats empty cells) go away.
        $width = 0;
        foreach ($rows as $cells) {
            foreach ($cells as $i => $cell) {
                if ($cell !== '') {
                    $width = max($width, $i + 1);
                }
            }
        }

        $line = fn (array $cells) => '| '.implode(' | ', array_map(
            fn ($i) => str_replace(['|', "\n", "\t"], ['\|', ' ', ' '], $cells[$i] ?? ''),
            range(0, $width - 1),
        )).' |';

        $lines = [$line($rows[0]), '| '.implode(' | ', array_fill(0, $width, '---')).' |'];
        foreach (array_slice($rows, 1) as $cells) {
            $lines[] = $line($cells);
        }

        return implode("\n", $lines);
    }

    /** List items stay on consecutive lines, every other block is a paragraph. */
    private function join(array $blocks): ?string
    {
        $out = '';
        $previous = null;

        foreach ($blocks as [$kind, $markdown]) {
            if ($previous !== null) {
                $out .= ($kind === 'list' && $previous === 'list') ? "\n" : "\n\n";
            }
            $out .= $markdown;
            $previous = $kind;
        }

        return trim($out) === '' ? null : $out;
    }

    private function oneLine(string $text): string
    {
        return trim(preg_replace('/\s*\n\s*/', ' ', $text) ?? $text);
    }

    /** @return array<string, string> */
    private function read(string $path, array $entries): array
    {
        $zip = new ZipArchive;

        if ($zip->open($path) !== true) {
            return [];
        }

        $parts = [];
        foreach ($entries as $entry) {
            // At most one byte past the limit is unpacked, whatever size the zip declares.
            $xml = $zip->getFromName($entry, self::MAX_PART_BYTES + 1);
            $xml = $xml !== false && strlen($xml) <= self::MAX_PART_BYTES ? $xml : false;
            if ($xml !== false) {
                $parts[$entry] = $xml;
            }
        }
        $zip->close();

        return $parts;
    }

    private function dom(?string $xml): ?DOMDocument
    {
        // Word and LibreOffice never write a DTD: one is refused, so its entities cannot expand
        // (LIBXML_PARSEHUGE lifts libxml's limit on that) into gigabytes of text.
        if ($xml === null || $xml === '' || stripos($xml, '<!DOCTYPE') !== false) {
            return null;
        }

        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        // No LIBXML_NOENT: entities are not expanded, so a crafted file cannot read local files.
        $loaded = $document->loadXML($xml, LIBXML_NONET | LIBXML_PARSEHUGE);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return $loaded ? $document : null;
    }

    /** @return list<DOMElement> */
    private function children(DOMNode $parent, string $namespace, ?string $name = null): array
    {
        $children = [];

        foreach ($parent->childNodes as $child) {
            if ($child instanceof DOMElement && $child->namespaceURI === $namespace && ($name === null || $child->localName === $name)) {
                $children[] = $child;
            }
        }

        return $children;
    }

    private function first(DOMNode $parent, string $namespace, string $name): ?DOMElement
    {
        return $this->children($parent, $namespace, $name)[0] ?? null;
    }

    private function attr(?DOMElement $element, string $namespace, string $name): ?string
    {
        if ($element === null || ! $element->hasAttributeNS($namespace, $name)) {
            return null;
        }

        return $element->getAttributeNS($namespace, $name);
    }
}
