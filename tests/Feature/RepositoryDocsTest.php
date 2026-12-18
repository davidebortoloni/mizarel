<?php

namespace Tests\Feature;

use App\Mcp\Servers\MizarelServer;
use App\Mcp\Tools\DocReadTool;
use App\Mcp\Tools\DocSearchTool;
use App\Mcp\Tools\DocWriteTool;
use App\Mcp\Tools\MemoryContextTool;
use App\Models\Document;
use App\Models\User;
use App\Services\Documents\RepositoryDocs;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Page;
use Tests\TestCase;

/** The documentation of the repositories, mirrored every night: read-only, with what it is worth for the agents. */
class RepositoryDocsTest extends TestCase
{
    use RefreshDatabase;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->dir = sys_get_temp_dir().'/mizarel-repo-docs-'.uniqid();
        config([
            'mizarel.repository_docs.remote' => 'git@git.example.com:acme/%s.git',
            'mizarel.repository_docs.file_url' => 'https://git.example.com/acme/{repo}/src/{branch}/{path}',
        ]);
        config(['mizarel.repository_docs.repositories' => [
            'backend' => ['scope' => 'backend', 'branch' => 'dev'],
            'media' => ['scope' => 'media', 'branch' => 'dev'],
        ]]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    /** What deploy/repo-docs.sh would export for one repository. */
    private function export(string $repo, array $files, string $branch = 'dev'): void
    {
        File::deleteDirectory("{$this->dir}/{$repo}");
        File::ensureDirectoryExists("{$this->dir}/{$repo}/files");
        file_put_contents("{$this->dir}/{$repo}/branch", "{$branch}\n");
        $manifest = '';

        foreach ($files as $path => $content) {
            File::ensureDirectoryExists(dirname("{$this->dir}/{$repo}/files/{$path}"));
            file_put_contents("{$this->dir}/{$repo}/files/{$path}", $content);
            $manifest .= "{$path}\t".sha1($content)."\t2026-10-14T10:00:00+02:00\n";
        }

        file_put_contents("{$this->dir}/{$repo}/manifest.tsv", $manifest);
    }

    private function import(): array
    {
        return app(RepositoryDocs::class)->import($this->dir);
    }

    public function test_the_documentation_is_mirrored_and_what_is_not_ours_is_left_out(): void
    {
        $this->export('backend', [
            'README.md' => "# Backend\n\nIl CMS delle redazioni.",
            'docs/analisi-autosave.md' => "# Analisi dell'autosave\n\nProponiamo di salvare ogni 30 secondi.",
            'docs/developers/setup.md' => "Come si installa in locale.",
            'docs/incidenti/2026-07-14-analytics.md' => "# Incidente Analytics\n\nIl 14/07 Analytics era giù.",
            'docs/superpowers/plans/piano.md' => '# Piano di un agente',
            '.agents/skills/x/SKILL.md' => '# Skill',
            'vendor/pkg/README.md' => '# Pacchetto',
            'CHANGELOG.md' => '# Changelog',
            'CLAUDE.md' => '# Istruzioni',
            'docs/server.md' => "DB_PASSWORD=Xk29fjs82KsLq0wZ\n",
        ]);

        $stats = $this->import();

        $this->assertSame(4, $stats['created']);
        $this->assertSame(['backend/docs/server.md'], $stats['skipped']);
        $this->assertSame(['media'], $stats['missing']);

        $analysis = Document::query()->where('repo_path', 'docs/analisi-autosave.md')->first();
        $this->assertSame('backend/backend-docs-analisi-autosave', $analysis->load('scope')->address());
        $this->assertSame("Analisi dell'autosave", $analysis->title);
        $this->assertSame('analysis', $analysis->nature);
        $this->assertSame('2026-10-14', $analysis->repo_updated_at->format('Y-m-d'));
        $this->assertSame('https://git.example.com/acme/backend/src/dev/docs/analisi-autosave.md', $analysis->repoUrl());
        $this->assertSame('guide', Document::query()->where('repo_path', 'docs/developers/setup.md')->value('nature'));
        $this->assertSame('report', Document::query()->where('repo_path', 'docs/incidenti/2026-07-14-analytics.md')->value('nature'));
        $this->assertSame('Backend', Document::query()->where('repo_path', 'README.md')->value('title'));
        $this->assertSame('Setup', Document::query()->where('repo_path', 'docs/developers/setup.md')->value('title'));
        $this->assertFalse(app(RepositoryDocs::class)->looksSecret("Imposta DB_PASSWORD nel file .env del server.\nTOKEN=<il token di DigitalOcean>"));
    }

    public function test_a_changed_file_is_a_new_version_and_a_removed_one_goes_to_the_archive(): void
    {
        $this->export('backend', ['docs/guida.md' => 'Prima versione.', 'docs/vecchio.md' => 'Da togliere.']);
        $this->import();

        $this->export('backend', ['docs/guida.md' => 'Seconda versione.']);
        $stats = $this->import();

        $this->assertSame(['created' => 0, 'updated' => 1, 'unchanged' => 0, 'archived' => 1], array_intersect_key($stats, array_flip(['created', 'updated', 'unchanged', 'archived'])));
        $guide = Document::query()->where('repo_path', 'docs/guida.md')->first();
        $this->assertSame(2, $guide->version);
        $this->assertSame('Seconda versione.', $guide->body);
        $this->assertNotNull(Document::query()->where('repo_path', 'docs/vecchio.md')->value('archived_at'));

        $this->assertSame(1, $this->import()['unchanged']);

        // A repository not fetched tonight is left as it is.
        File::deleteDirectory("{$this->dir}/backend");
        $this->assertSame(['backend', 'media'], $this->import()['missing']);
        $this->assertNull($guide->refresh()->archived_at);
    }

    public function test_the_pdf_or_word_export_of_a_markdown_file_is_not_mirrored_twice(): void
    {
        $docs = app(RepositoryDocs::class);
        $this->assertSame(
            ['docs/nota.pdf', 'docs/nota.docx'],
            $docs->twins(['docs/nota.md', 'docs/nota.pdf', 'docs/nota.docx', 'docs/altra.pdf', 'guide/nota.pdf', 'docs/appunti.txt', 'docs/appunti.pdf']),
        );

        // Mirrored before the rule: the PDF goes to the archive, the Markdown stays.
        $this->export('backend', ['docs/nota.pdf' => '%PDF-1.4 nota', 'docs/altra.pdf' => '%PDF-1.4 altra']);
        $this->import();
        $this->export('backend', ['docs/nota.md' => "# Nota\n\nIl testo.", 'docs/nota.pdf' => '%PDF-1.4 nota', 'docs/altra.pdf' => '%PDF-1.4 altra']);
        $stats = $this->import();

        $this->assertSame(1, $stats['created']);
        $this->assertSame(1, $stats['archived']);
        $this->assertNotNull(Document::query()->where('repo_path', 'docs/nota.pdf')->value('archived_at'));
        $this->assertNull(Document::query()->where('repo_path', 'docs/nota.md')->value('archived_at'));
        $this->assertNull(Document::query()->where('repo_path', 'docs/altra.pdf')->value('archived_at'));
    }

    public function test_a_repository_given_a_new_scope_waits_for_it_then_its_documents_follow(): void
    {
        $this->export('backend', ['docs/guida.md' => '# Guida']);
        $this->import();

        config(['mizarel.repository_docs.repositories.backend.scope' => 'cms']);
        $stats = $this->import();
        $this->assertSame(['backend → cms'], $stats['no_scope']);
        $this->assertSame(0, $stats['archived']);
        $this->assertSame('backend', Document::query()->first()->scope->key);

        \App\Models\Scope::query()->create(['key' => 'cms', 'name' => 'CMS', 'description' => 'x', 'position' => 1]);
        $stats = $this->import();
        $this->assertSame([1, 1], [$stats['moved'], $stats['unchanged']]);
        $this->assertSame('cms/backend-docs-guida', Document::query()->first()->load('scope')->address());
    }

    public function test_the_agents_read_what_a_document_is_worth_and_cannot_change_it(): void
    {
        $this->export('backend', ['docs/analisi-autosave.md' => "# Analisi dell'autosave\n\nProponiamo di salvare ogni 30 secondi."]);
        $this->import();
        $writer = User::factory()->create(['role' => 'writer']);

        MizarelServer::actingAs($writer)->tool(DocReadTool::class, ['address' => 'backend/backend-docs-analisi-autosave'])
            ->assertOk()
            ->assertSee(['⚠ Document from the repository backend (branch dev), `docs/analisi-autosave.md`, last changed in the repository on 2026-10-14. This is an analysis or a proposal', 'in the repository: https://git.example.com/acme/backend/src/dev/docs/analisi-autosave.md', 'Proponiamo di salvare']);

        MizarelServer::actingAs($writer)->tool(DocSearchTool::class, ['query' => 'autosave'])
            ->assertOk()->assertSee('backend/backend-docs-analisi-autosave (from the repository backend, analysis or proposal, 2026-10-14)');

        MizarelServer::actingAs($writer)->tool(DocWriteTool::class, [
            'address' => 'backend/backend-docs-analisi-autosave', 'title' => 'x', 'description' => 'x', 'body' => 'x', 'version' => 1,
        ])->assertHasErrors(['comes from the repository backend and is changed there']);

        MizarelServer::actingAs($writer)->tool(MemoryContextTool::class, ['scope' => 'backend'])
            ->assertOk()
            ->assertSee(['## Documents from the repositories', "1 documents taken every night from the team's repositories (`backend` 1)", 'They are changed in the repository, not here.'])
            ->assertDontSee('backend/backend-docs-analisi-autosave');
    }

    public function test_the_page_shows_the_origin_and_an_admin_corrects_the_nature(): void
    {
        $this->export('backend', ['docs/varie.md' => 'Appunti.']);
        $this->import();
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->get('/documents/backend/backend-docs-varie')->assertInertia(fn (Page $page) => $page
            ->where('document.repo.name', 'backend')
            ->where('document.repo.natureLabel', 'Document')
            ->where('document.repo.url', 'https://git.example.com/acme/backend/src/dev/docs/varie.md'));

        $this->actingAs($admin)->post('/documents/backend/backend-docs-varie/nature', ['nature' => 'analysis'])->assertRedirect();
        $this->assertSame('analysis', Document::query()->value('nature'));

        // The nightly mirror keeps what the admin chose.
        $this->export('backend', ['docs/varie.md' => 'Appunti cambiati.']);
        $this->import();
        $this->assertSame('analysis', Document::query()->value('nature'));

        $this->actingAs($admin)->get('/documents/backend/backend-docs-varie/edit')
            ->assertRedirect('https://git.example.com/acme/backend/src/dev/docs/varie.md');
        $this->actingAs(User::factory()->create(['role' => 'writer']))->post('/documents/backend/backend-docs-varie/nature', ['nature' => 'guide'])->assertForbidden();
    }

    public function test_the_command_lists_the_repositories_for_the_script(): void
    {
        Artisan::call('mizarel:repo-docs', ['--list' => true]);

        $this->assertSame(
            "backend git@git.example.com:acme/backend.git dev\nmedia git@git.example.com:acme/media.git dev",
            trim(Artisan::output()),
        );
    }

    public function test_the_filter_for_the_script_leaves_out_the_twins(): void
    {
        $stdin = tmpfile();
        fwrite($stdin, "docs/nota.md\ndocs/nota.pdf\ndocs/altra.pdf\nsrc/App.php\n");
        rewind($stdin);

        $this->assertSame(['docs/nota.md', 'docs/altra.pdf'], app(RepositoryDocs::class)->filter($stdin));
    }
}
