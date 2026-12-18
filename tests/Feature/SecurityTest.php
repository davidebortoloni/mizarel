<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Documents\RepositoryDocs;
use App\Services\Documents\TextExtractor;
use App\Services\Documents\WordToMarkdown;
use App\Support\Markdown;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

/** The locks: who reaches what, what a file can do in the browser, what crafted input cannot do. */
class SecurityTest extends TestCase
{
    use RefreshDatabase;

    private const INITIALIZE = ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize', 'params' => [
        'protocolVersion' => '2025-06-18', 'capabilities' => [], 'clientInfo' => ['name' => 'test', 'version' => '1'],
    ]];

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

    public function test_a_browser_session_is_not_a_key_for_the_mcp_endpoint(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->postJson('/mcp', self::INITIALIZE)
            ->assertUnauthorized();
    }

    public function test_readers_and_writers_stay_out_of_what_is_not_theirs(): void
    {
        $reader = User::factory()->create(['role' => 'reader']);
        $writer = User::factory()->create(['role' => 'writer']);

        $this->actingAs($reader)->post('/entries', ['scope' => 'general', 'name' => 'x', 'type' => 'rule', 'description' => 'x', 'body' => 'x'])->assertForbidden();
        $this->actingAs($reader)->post('/documents', ['scope' => 'general', 'title' => 'x', 'description' => 'x', 'mode' => 'text', 'body' => 'x'])->assertForbidden();
        $this->actingAs($reader)->post('/scopes', ['key' => 'x', 'name' => 'x', 'description' => 'x'])->assertForbidden();
        $this->actingAs($reader)->post('/preview', ['body' => 'x'])->assertForbidden();

        foreach ([$reader, $writer] as $user) {
            $this->actingAs($user)->get('/admin/users')->assertForbidden();
            $this->actingAs($user)->put('/admin/settings', ['memory_language' => 'it'])->assertForbidden();
            $this->actingAs($user)->post('/admin/users', ['name' => 'x', 'email' => 'x@example.com', 'role' => 'admin'])->assertForbidden();
            $this->actingAs($user)->put("/admin/users/{$user->id}", ['role' => 'admin', 'is_active' => true])->assertForbidden();
        }

        $this->assertSame('reader', $reader->fresh()->role);
        $this->assertSame('writer', $writer->fresh()->role);
    }

    public function test_every_answer_carries_the_security_headers(): void
    {
        $this->get('/login')->assertOk()
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy', 'same-origin');

        $this->postJson('/mcp', self::INITIALIZE)->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_pages_allow_only_their_own_scripts_and_pictures(): void
    {
        $response = $this->get('/login')->assertOk();
        $policy = $response->headers->get('Content-Security-Policy');

        // The inline theme script carries the nonce of this answer, and only scripts with it may run inline.
        preg_match('/<script nonce="([^"]+)">/', $response->getContent(), $match);
        $this->assertNotEmpty($match[1] ?? null);
        $this->assertStringContainsString("script-src 'self' 'nonce-{$match[1]}'", $policy);
        $this->assertStringNotContainsString('unsafe-eval', $policy);
        $this->assertStringContainsString("img-src 'self' data: blob:;", $policy);
        $this->assertStringContainsString("object-src 'none'", $policy);
        $this->assertStringContainsString("frame-ancestors 'self'", $policy);

        // A new nonce every time.
        $this->assertStringNotContainsString($match[1], $this->get('/login')->headers->get('Content-Security-Policy'));

        // Pictures from other sites only when the installation lists them.
        config(['mizarel.csp_img_src' => 'https://wiki.example.com']);
        $this->assertStringContainsString("img-src 'self' data: blob: https://wiki.example.com", $this->get('/login')->headers->get('Content-Security-Policy'));

        // The MCP endpoint answers JSON: no page policy there.
        $this->assertFalse($this->postJson('/mcp', self::INITIALIZE)->headers->has('Content-Security-Policy'));
    }

    public function test_files_cannot_run_scripts_in_the_origin(): void
    {
        Storage::fake('local');
        $writer = User::factory()->create(['role' => 'writer']);

        foreach (['schema.png' => "\x89PNG\r\n\x1a\nfinto", 'manuale.pdf' => '%PDF-1.4 finto', 'pagina.html' => '<script>alert(1)</script>', 'logo.svg' => '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'] as $name => $content) {
            $this->actingAs($writer)->post('/documents', [
                'scope' => 'backend', 'mode' => 'file', 'title' => pathinfo($name, PATHINFO_FILENAME), 'description' => 'x',
                'file' => UploadedFile::fake()->createWithContent($name, $content),
            ])->assertRedirect();
        }

        $picture = $this->get('/documents/backend/schema/view')->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->assertStringContainsString('sandbox', (string) $picture->headers->get('Content-Security-Policy'));

        // A PDF keeps the browser's viewer, which a sandbox would block.
        $this->get('/documents/backend/manuale/view')->assertOk()->assertHeader('Content-Type', 'application/pdf')->assertHeaderMissing('Content-Security-Policy');

        $this->get('/documents/backend/logo/view')->assertNotFound();
        $this->get('/documents/backend/pagina/view')->assertNotFound();

        foreach (['pagina', 'logo'] as $slug) {
            $download = $this->get("/documents/backend/{$slug}/file")->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
            $this->assertStringStartsWith('attachment;', (string) $download->headers->get('Content-Disposition'));
            $this->assertStringContainsString('sandbox', (string) $download->headers->get('Content-Security-Policy'));
        }
    }

    public function test_markdown_never_makes_script_links(): void
    {
        $html = Markdown::render("[a](javascript:alert(1)) [b](JaVaScRiPt:alert(1)) [c](data:text/html;base64,PHNjcmlwdD4=) <javascript:alert(1)> <img src=x onerror=alert(1)>");

        $this->assertDoesNotMatchRegularExpression('/(href|src)\s*=\s*["\']?\s*(javascript|data):/i', $html);
        $this->assertStringNotContainsString('<img', $html);
        $this->assertStringContainsString('&lt;img src=x onerror=alert(1)&gt;', $html);
    }

    public function test_a_word_file_with_a_dtd_does_not_expand_its_entities(): void
    {
        $w = 'xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"';
        $entities = '<!ENTITY a "aaaaaaaaaa">';
        for ($i = 1; $i <= 9; $i++) {
            $previous = $i === 1 ? 'a' : 'e'.($i - 1);
            $entities .= "<!ENTITY e{$i} \"".str_repeat("&{$previous};", 10).'">';
        }

        $file = $this->zip('bomba.docx', [
            'word/document.xml' => "<?xml version=\"1.0\"?><!DOCTYPE w:document [{$entities}]><w:document {$w}><w:body><w:p><w:r><w:t>prima &e9;</w:t></w:r></w:p></w:body></w:document>",
        ]);

        $result = app(TextExtractor::class)->extract($file->getPathname(), 'bomba.docx');

        $this->assertLessThan(10_000, strlen($result['text']));
        $this->assertNull((new WordToMarkdown)->docx($file->getPathname()));
    }

    public function test_a_word_part_too_big_once_unzipped_is_not_read(): void
    {
        $w = 'xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"';
        $paragraph = '<w:p><w:r><w:t>testo</w:t></w:r></w:p>';
        $xml = "<w:document {$w}><w:body>".str_repeat($paragraph, intdiv(WordToMarkdown::MAX_PART_BYTES, strlen($paragraph)) + 10).'</w:body></w:document>';
        $file = $this->zip('enorme.docx', ['word/document.xml' => $xml]);
        unset($xml);

        $this->assertSame(['text' => '', 'extracted' => false], app(TextExtractor::class)->extract($file->getPathname(), 'enorme.docx'));
    }

    public function test_the_secrets_check_is_fast_and_fails_closed(): void
    {
        $docs = app(RepositoryDocs::class);

        $started = microtime(true);
        $this->assertFalse($docs->looksSecret(str_repeat('password', 200_000)));
        $this->assertLessThan(5, microtime(true) - $started);
        $this->assertTrue($docs->looksSecret('DB_PASSWORD=Xk29fjs02kdlLq93ks'));

        // When the regex engine gives up, the file counts as one with a secret.
        $jit = ini_get('pcre.jit');
        $limit = ini_get('pcre.backtrack_limit');
        ini_set('pcre.jit', '0');
        ini_set('pcre.backtrack_limit', '1');

        try {
            @preg_match('/(a+)+$/', str_repeat('a', 30).'b');

            if (preg_last_error() === PREG_NO_ERROR) {
                $this->markTestSkipped('the regex engine does not honour the backtrack limit here');
            }

            $this->assertTrue($docs->looksSecret(str_repeat('the password is kept in the vault ', 50)));
        } finally {
            ini_set('pcre.jit', (string) $jit);
            ini_set('pcre.backtrack_limit', (string) $limit);
        }
    }

    public function test_the_mirror_leaves_out_repositories_that_could_be_read_as_options_or_paths(): void
    {
        config([
            'mizarel.repository_docs.remote' => 'git@git.example.com:acme/%s.git',
            'mizarel.repository_docs.repositories' => [
                'backend' => ['scope' => 'backend', 'branch' => 'dev'],
                '../etc' => ['scope' => 'backend', 'branch' => 'dev'],
                '-oProxyCommand=x' => ['scope' => 'backend', 'branch' => 'dev'],
                'media' => ['scope' => 'media', 'branch' => '--upload-pack=touch /tmp/x'],
                'importer' => ['scope' => 'importer', 'branch' => 'feature/../../x'],
            ],
        ]);

        $this->assertSame(['backend'], array_keys(app(RepositoryDocs::class)->repositories()));

        config(['mizarel.repository_docs.remote' => '--upload-pack=touch /tmp/x %s']);
        $this->assertSame([], app(RepositoryDocs::class)->repositories());

        config(['mizarel.repository_docs.remote' => 'git@git.example.com:acme/%s.git']);
        Artisan::call('mizarel:repo-docs', ['--list' => true]);
        $this->assertSame('backend git@git.example.com:acme/backend.git dev', trim(Artisan::output()));
    }

    public function test_the_invitation_page_is_rate_limited(): void
    {
        for ($i = 0; $i < 30; $i++) {
            $this->get('/invite/'.str_repeat('x', 48))->assertOk();
        }

        $this->get('/invite/'.str_repeat('x', 48))->assertStatus(429);
    }
}
