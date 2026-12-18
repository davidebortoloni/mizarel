<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\MemoryEntry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Page;
use Tests\TestCase;
use ZipArchive;

/** The pages: login, memory, documents, the connect page and the admin pages, through what Inertia gives to Vue. */
class WebPagesTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role = 'writer'): User
    {
        return User::factory()->create(['role' => $role, 'name' => ucfirst($role).' Test']);
    }

    public function test_guests_go_to_login_and_a_deactivated_user_cannot_log_in(): void
    {
        $this->get('/entries')->assertRedirect('/login');
        $this->get('/login')->assertOk()->assertInertia(fn (Page $page) => $page->component('auth/Login'));

        $user = User::factory()->create(['email' => 'a@example.test', 'password' => 'una-password-lunga', 'is_active' => false]);
        $this->post('/login', ['email' => 'a@example.test', 'password' => 'una-password-lunga'])->assertSessionHasErrors('email');
        $this->assertGuest();

        $user->update(['is_active' => true]);
        $this->post('/login', ['email' => 'a@example.test', 'password' => 'una-password-lunga'])->assertRedirect('/entries');
        $this->assertAuthenticatedAs($user);
    }

    public function test_a_writer_creates_edits_and_archives_an_entry(): void
    {
        $writer = $this->user();

        $this->actingAs($writer)->get('/entries/new')->assertOk()->assertInertia(fn (Page $page) => $page->component('memory/Form')->where('entry', null));
        $this->actingAs($writer)->post('/entries', [
            'scope' => 'general', 'name' => 'stile-codice', 'type' => 'rule',
            'description' => 'Come si scrive il codice', 'body' => "Solo con **./lint.sh**.\n\n<script>alert(1)</script>",
        ])->assertRedirect('/entries/general/stile-codice');

        $this->actingAs($writer)->get('/entries/general/stile-codice')->assertOk()->assertInertia(fn (Page $page) => $page
            ->component('memory/Show')
            ->where('entry.address', 'general/stile-codice')
            ->where('entry.html', fn ($html) => str_contains($html, '<strong>./lint.sh</strong>') && ! str_contains($html, '<script>alert(1)</script>')));

        $this->actingAs($writer)->get('/entries?q=codice')->assertInertia(fn (Page $page) => $page
            ->component('memory/Index')
            ->has('entries', 1)
            ->where('entries.0.address', 'general/stile-codice'));

        // A stale version goes back to the form with the reason.
        $this->actingAs($writer)->from('/entries/general/stile-codice/edit')->put('/entries/general/stile-codice', [
            'scope' => 'general', 'name' => 'stile-codice', 'type' => 'rule', 'description' => 'x', 'body' => 'y', 'version' => 5,
        ])->assertRedirect('/entries/general/stile-codice/edit')->assertSessionHasErrors('store');

        $this->actingAs($writer)->put('/entries/general/stile-codice', [
            'scope' => 'backend', 'name' => 'stile-codice', 'type' => 'rule', 'description' => 'Stile nel backend', 'body' => 'Con ./lint.sh.', 'version' => 1,
        ])->assertRedirect('/entries/backend/stile-codice');

        $this->actingAs($writer)->post('/entries/backend/stile-codice/archive')->assertRedirect('/entries/backend/stile-codice');
        $this->assertNotNull(MemoryEntry::query()->first()->archived_at);
    }

    public function test_a_reader_reads_but_cannot_write(): void
    {
        $reader = $this->user('reader');

        $this->actingAs($reader)->get('/entries')->assertOk()->assertInertia(fn (Page $page) => $page->where('auth.user.canWrite', false));
        $this->actingAs($reader)->get('/entries/new')->assertForbidden();
        $this->actingAs($reader)->post('/entries', ['scope' => 'general'])->assertForbidden();
        $this->actingAs($reader)->get('/documents/new')->assertForbidden();
        $this->actingAs($reader)->get('/admin/users')->assertForbidden();
    }

    public function test_a_word_file_is_uploaded_its_text_extracted_and_a_new_version_kept(): void
    {
        Storage::fake('local');
        $writer = $this->user();

        $this->actingAs($writer)->post('/documents', [
            'scope' => 'backend', 'mode' => 'file', 'title' => 'Specifica lock contenuti', 'description' => 'La specifica del lock',
            'file' => $this->docx('Il lock scade dopo 30 minuti.'),
        ])->assertRedirect('/documents/backend/specifica-lock-contenuti')->assertSessionHas('status', 'Document uploaded.');

        $document = Document::query()->first();
        $this->assertSame('Il lock scade dopo 30 minuti.', $document->body);
        Storage::disk('local')->assertExists($document->file_path);

        // A new version of a file arrives as multipart POST with the method spoofed, like the Vue form sends it.
        $this->actingAs($writer)->post('/documents/backend/specifica-lock-contenuti', [
            '_method' => 'put', 'title' => 'Specifica lock contenuti', 'description' => 'La specifica del lock', 'version' => 1,
            'file' => $this->docx('Il lock scade dopo 20 minuti.'), 'note' => 'nuova durata',
        ])->assertRedirect('/documents/backend/specifica-lock-contenuti')->assertSessionHas('status', 'New version saved.');

        $this->assertSame(2, $document->refresh()->version);

        $this->actingAs($writer)->get('/documents/backend/specifica-lock-contenuti')->assertInertia(fn (Page $page) => $page
            ->component('documents/Show')
            ->where('document.body', 'Il lock scade dopo 20 minuti.')
            ->where('document.note', 'nuova durata')
            ->has('versions', 1)
            ->where('versions.0.version', 1));

        $this->actingAs($writer)->get('/documents/backend/specifica-lock-contenuti/file?version=1')->assertOk()->assertDownload('specifica.docx');
        $this->actingAs($writer)->get('/documents?q=20+minuti')->assertInertia(fn (Page $page) => $page->has('documents', 1));
    }

    public function test_a_text_document_is_written(): void
    {
        $writer = $this->user();

        $this->actingAs($writer)->post('/documents', [
            'scope' => 'general', 'mode' => 'text', 'title' => 'Passaggio di consegne', 'description' => 'Cosa resta aperto', 'body' => "# Aperti\n\n- #2754",
        ])->assertRedirect('/documents/general/passaggio-di-consegne');

        $this->actingAs($writer)->get('/documents/general/passaggio-di-consegne')->assertInertia(fn (Page $page) => $page
            ->component('documents/Show')
            ->where('document.html', fn ($html) => str_contains($html, '<h1>Aperti</h1>')));
    }

    public function test_the_connect_page_makes_one_key_per_person(): void
    {
        $writer = $this->user();

        $this->actingAs($writer)->get('/connect')->assertOk()->assertInertia(fn (Page $page) => $page
            ->component('Connect')->where('token', null)->where('existing', null)->where('url', url('/mcp')));
        $this->actingAs($writer)->post('/connect/key')->assertRedirect('/connect');
        $this->actingAs($writer)->post('/connect/key')->assertRedirect('/connect');

        $this->assertSame(1, $writer->tokens()->count());
        $this->assertSame(['mcp'], $writer->tokens()->first()->abilities);

        $this->actingAs($writer)->withSession(['new_token' => '1|abc'])->get('/connect')->assertInertia(fn (Page $page) => $page->where('token', '1|abc'));
    }

    public function test_the_admin_adds_a_person_and_deactivating_revokes_the_keys(): void
    {
        $admin = $this->user('admin');

        $this->actingAs($admin)->post('/admin/users', ['name' => 'Giulia Verdi', 'email' => 'giulia@example.test', 'role' => 'writer'])
            ->assertRedirect('/admin/users')->assertSessionHas('invite');

        $giulia = User::query()->where('email', 'giulia@example.test')->first();
        $giulia->createToken('agent', ['mcp']);

        $this->actingAs($admin)->put("/admin/users/{$giulia->id}", ['role' => 'reader', 'is_active' => 0])->assertRedirect();
        $giulia->refresh();
        $this->assertSame('reader', $giulia->role);
        $this->assertFalse($giulia->is_active);
        $this->assertSame(0, $giulia->tokens()->count());

        $this->actingAs($admin)->put("/admin/users/{$admin->id}", ['role' => 'writer', 'is_active' => 1])->assertSessionHasErrors('store');
        $this->actingAs($admin)->get('/scopes')->assertInertia(fn (Page $page) => $page->component('Scopes')->where('scopes.1.key', 'backend'));
        $this->actingAs($admin)->get('/admin/users')->assertInertia(fn (Page $page) => $page->component('admin/Users')->has('users', 2));
    }

    private function docx(string $text): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'docx');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"/>');
        $zip->addFromString('word/document.xml', '<?xml version="1.0"?><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body><w:p><w:r><w:t>'.htmlspecialchars($text).'</w:t></w:r></w:p></w:body></w:document>');
        $zip->close();

        return new UploadedFile($path, 'Specifica.docx', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', null, true);
    }
}
