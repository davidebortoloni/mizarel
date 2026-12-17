<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\User;
use App\Services\Documents\TextExtractor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Page;
use Tests\TestCase;
use ZipArchive;

/** Every uploaded file gets the view that suits it; Word and OpenDocument become Markdown. */
class DocumentViewsTest extends TestCase
{
    use RefreshDatabase;

    private User $writer;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->writer = User::factory()->create(['role' => 'writer']);
    }

    private function upload(UploadedFile $file, string $title): Document
    {
        $this->actingAs($this->writer)->post('/documenti', [
            'scope' => 'backend', 'mode' => 'file', 'title' => $title, 'description' => 'Un file di prova', 'file' => $file,
        ])->assertRedirect();

        return Document::query()->latest('id')->first();
    }

    private function zip(string $name, array $entries): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'doc');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        foreach ($entries as $entry => $content) {
            $zip->addFromString($entry, $content);
        }
        $zip->close();

        return new UploadedFile($path, $name, null, null, true);
    }

    private function docx(): UploadedFile
    {
        $w = 'xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"';
        $p = fn (string $runs, string $props = '') => "<w:p><w:pPr>{$props}</w:pPr>{$runs}</w:p>";
        $r = fn (string $text, string $props = '') => "<w:r><w:rPr>{$props}</w:rPr><w:t xml:space=\"preserve\">{$text}</w:t></w:r>";
        $cell = fn (string $text) => '<w:tc>'.$p($r($text)).'</w:tc>';

        $body = $p($r('Specifica del lock'), '<w:pStyle w:val="Titolo1"/>')
            .$p($r('Il lock ').$r('scade', '<w:b/>').$r(' dopo ').$r('30 minuti', '<w:i/>').$r('.'))
            .$p($r('Primo punto'), '<w:numPr><w:ilvl w:val="0"/><w:numId w:val="1"/></w:numPr>')
            .$p($r('Sotto punto'), '<w:numPr><w:ilvl w:val="1"/><w:numId w:val="1"/></w:numPr>')
            .$p($r('Passo uno'), '<w:numPr><w:ilvl w:val="0"/><w:numId w:val="2"/></w:numPr>')
            .$p('<w:hyperlink r:id="rId9">'.$r('il ticket').'</w:hyperlink>')
            .'<w:tbl><w:tr>'.$cell('Campo').$cell('Valore').'</w:tr><w:tr>'.$cell('durata').$cell('30 | 20').'</w:tr></w:tbl>';

        $styles = "<w:styles {$w}><w:style w:type=\"paragraph\" w:styleId=\"Titolo1\"><w:name w:val=\"heading 1\"/></w:style></w:styles>";
        $numbering = "<w:numbering {$w}>"
            .'<w:abstractNum w:abstractNumId="10"><w:lvl w:ilvl="0"><w:numFmt w:val="bullet"/></w:lvl><w:lvl w:ilvl="1"><w:numFmt w:val="bullet"/></w:lvl></w:abstractNum>'
            .'<w:abstractNum w:abstractNumId="20"><w:lvl w:ilvl="0"><w:numFmt w:val="decimal"/></w:lvl></w:abstractNum>'
            .'<w:num w:numId="1"><w:abstractNumId w:val="10"/></w:num><w:num w:numId="2"><w:abstractNumId w:val="20"/></w:num></w:numbering>';
        $relations = '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId9" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/hyperlink" Target="https://tickets.example.com/issues/2754" TargetMode="External"/></Relationships>';

        return $this->zip('Specifica.docx', [
            'word/document.xml' => "<?xml version=\"1.0\"?><w:document {$w}><w:body>{$body}</w:body></w:document>",
            'word/styles.xml' => $styles,
            'word/numbering.xml' => $numbering,
            'word/_rels/document.xml.rels' => $relations,
        ]);
    }

    public function test_a_word_file_becomes_markdown_with_headings_lists_formatting_links_and_tables(): void
    {
        $document = $this->upload($this->docx(), 'Specifica lock');

        $this->assertSame(implode("\n", [
            '# Specifica del lock',
            '',
            'Il lock **scade** dopo *30 minuti*.',
            '',
            '- Primo punto',
            '    - Sotto punto',
            '1. Passo uno',
            '',
            '[il ticket](https://tickets.example.com/issues/2754)',
            '',
            '| Campo | Valore |',
            '| --- | --- |',
            '| durata | 30 \| 20 |',
        ]), $document->body);

        $this->get('/documenti/backend/specifica-lock')->assertInertia(fn (Page $page) => $page
            ->where('document.view', 'markdown')
            ->where('document.html', fn (string $html) => str_contains($html, '<h1>Specifica del lock</h1>')
                && str_contains($html, '<strong>scade</strong>')
                && str_contains($html, '<table>')));
    }

    public function test_an_open_document_becomes_markdown_too(): void
    {
        $text = 'xmlns:office="urn:oasis:names:tc:opendocument:xmlns:office:1.0" xmlns:text="urn:oasis:names:tc:opendocument:xmlns:text:1.0" xmlns:style="urn:oasis:names:tc:opendocument:xmlns:style:1.0" xmlns:fo="urn:oasis:names:tc:opendocument:xmlns:xsl-fo-compatible:1.0" xmlns:xlink="http://www.w3.org/1999/xlink" xmlns:table="urn:oasis:names:tc:opendocument:xmlns:table:1.0"';
        $content = "<?xml version=\"1.0\"?><office:document-content {$text}>"
            .'<office:automatic-styles><style:style style:name="T1" style:family="text"><style:text-properties fo:font-weight="bold"/></style:style>'
            .'<text:list-style style:name="L1"><text:list-level-style-number text:level="1"/></text:list-style></office:automatic-styles>'
            .'<office:body><office:text>'
            .'<text:h text:outline-level="2">Procedura</text:h>'
            .'<text:p>Prima <text:span text:style-name="T1">ferma</text:span> il servizio.</text:p>'
            .'<text:list text:style-name="L1"><text:list-item><text:p>uno</text:p></text:list-item><text:list-item><text:p>due</text:p></text:list-item></text:list>'
            .'</office:text></office:body></office:document-content>';

        $document = $this->upload($this->zip('procedura.odt', ['content.xml' => $content]), 'Procedura');

        $this->assertSame("## Procedura\n\nPrima **ferma** il servizio.\n\n1. uno\n1. due", $document->body);
    }

    public function test_markdown_files_are_rendered_and_code_and_text_get_their_view(): void
    {
        $this->upload(UploadedFile::fake()->createWithContent('note.md', "# Note\n\n- uno"), 'Note');
        $this->upload(UploadedFile::fake()->createWithContent('config.json', '{"a":1,"b":[1,2]}'), 'Config');
        $this->upload(UploadedFile::fake()->createWithContent('pool.conf', "[mizarel]\nuser = nginx"), 'Pool');
        $this->upload(UploadedFile::fake()->createWithContent('errori.log', 'riga uno'), 'Errori');

        $this->get('/documenti/backend/note')->assertInertia(fn (Page $page) => $page
            ->where('document.view', 'markdown')
            ->where('document.html', fn (string $html) => str_contains($html, '<h1>Note</h1>')));
        $this->get('/documenti/backend/config')->assertInertia(fn (Page $page) => $page->where('document.view', 'code')->where('document.language', 'json'));
        $this->get('/documenti/backend/pool')->assertInertia(fn (Page $page) => $page->where('document.view', 'code')->where('document.language', 'conf'));
        $this->get('/documenti/backend/errori')->assertInertia(fn (Page $page) => $page->where('document.view', 'text')->where('document.inlineUrl', null));
    }

    public function test_pdfs_and_pictures_are_served_inline_and_nothing_else_is(): void
    {
        $this->upload(UploadedFile::fake()->createWithContent('schema.png', "\x89PNG\r\n\x1a\nfinto"), 'Schema');
        $this->upload(UploadedFile::fake()->createWithContent('manuale.pdf', '%PDF-1.4 finto'), 'Manuale');
        $this->upload(UploadedFile::fake()->createWithContent('pagina.html', '<script>alert(1)</script>'), 'Pagina');

        $this->get('/documenti/backend/schema')->assertInertia(fn (Page $page) => $page
            ->where('document.view', 'image')
            ->where('document.inlineUrl', fn (string $url) => str_contains($url, '/documenti/backend/schema/vedi')));

        $this->get('/documenti/backend/schema/vedi')->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Content-Disposition', 'inline; filename=schema.png');

        $this->get('/documenti/backend/manuale')->assertInertia(fn (Page $page) => $page->where('document.view', 'pdf'));
        $this->get('/documenti/backend/manuale/vedi')->assertOk()->assertHeader('Content-Type', 'application/pdf');

        // An HTML file is shown as code, never served to the browser as a page.
        $this->get('/documenti/backend/pagina')->assertInertia(fn (Page $page) => $page->where('document.view', 'code')->where('document.language', 'xml'));
        $this->get('/documenti/backend/pagina/vedi')->assertNotFound();
    }

    public function test_a_broken_word_file_falls_back_to_the_plain_text(): void
    {
        $file = $this->zip('rotto.docx', ['word/document.xml' => '<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body><w:p><w:r><w:t>testo</w:t></w:r></w:p>']);

        $this->assertSame(['text' => 'testo', 'extracted' => true], app(TextExtractor::class)->extract($file->getPathname(), 'rotto.docx'));
    }
}
