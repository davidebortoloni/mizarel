<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\CsvTable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Page;
use Tests\TestCase;

/** The table view of an uploaded CSV: separator, header, pages and the filter over the whole file. */
class CsvTableTest extends TestCase
{
    use RefreshDatabase;

    private User $writer;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->writer = User::factory()->create(['role' => 'writer']);
    }

    private function upload(string $name, string $content, string $title = 'Tag cancellati'): void
    {
        $this->actingAs($this->writer)->post('/documenti', [
            'scope' => 'backend', 'mode' => 'file', 'title' => $title, 'description' => 'Un file di prova',
            'file' => UploadedFile::fake()->createWithContent($name, $content),
        ])->assertRedirect();
    }

    public function test_the_separator_is_guessed_from_the_first_line(): void
    {
        $this->assertSame(';', CsvTable::delimiter("id;name;info\n1;a;b"));
        $this->assertSame(',', CsvTable::delimiter("id,name,\"a;b;c\"\n1,a,b"));
        $this->assertSame("\t", CsvTable::delimiter("id\tname\n1\ta"));
        $this->assertSame(',', CsvTable::delimiter('una sola colonna'));
    }

    public function test_quoted_cells_keep_separators_and_new_lines(): void
    {
        $rows = CsvTable::parse("id;note\n1;\"uno; due\"\n\n2;\"riga\naccapo\"\n", ';');

        $this->assertSame([['id', 'note'], ['1', 'uno; due'], ['2', "riga\naccapo"]], $rows);
    }

    public function test_a_csv_document_is_shown_as_a_table_a_page_at_a_time(): void
    {
        $lines = ['id;name;operation'];
        for ($i = 1; $i <= 450; $i++) {
            $lines[] = "{$i};tag {$i};cancellare";
        }
        $this->upload('tags.csv', "\u{FEFF}".implode("\n", $lines));

        $this->get('/documenti/backend/tag-cancellati')->assertInertia(fn (Page $page) => $page
            ->component('documents/Show')
            ->where('document.view', 'table'));

        $this->getJson('/documenti/backend/tag-cancellati/righe')
            ->assertOk()
            ->assertJsonPath('header', ['id', 'name', 'operation'])
            ->assertJsonPath('total', 450)
            ->assertJsonPath('pages', 3)
            ->assertJsonCount(200, 'rows')
            ->assertJsonPath('rows.0', ['n' => 1, 'cells' => ['1', 'tag 1', 'cancellare']]);

        $this->getJson('/documenti/backend/tag-cancellati/righe?page=3')
            ->assertJsonPath('page', 3)
            ->assertJsonCount(50, 'rows')
            ->assertJsonPath('rows.0.n', 401);

        // A page past the end gives the last one.
        $this->getJson('/documenti/backend/tag-cancellati/righe?page=99')->assertJsonPath('page', 3);
    }

    public function test_the_filter_searches_every_row_with_all_the_words_case_aside(): void
    {
        $this->upload('tags.csv', "id;name;info\n8;elezioni israele;accorpato\n92;Aeroporto di Firenze;accorpato\n93;Firenze centro;cancellare\n");

        $this->getJson('/documenti/backend/tag-cancellati/righe?q=firenze')
            ->assertJsonPath('matched', 2)
            ->assertJsonPath('total', 3);

        $this->getJson('/documenti/backend/tag-cancellati/righe?q='.urlencode('FIRENZE accorpato'))
            ->assertJsonPath('matched', 1)
            ->assertJsonPath('rows.0', ['n' => 2, 'cells' => ['92', 'Aeroporto di Firenze', 'accorpato']]);

        $this->getJson('/documenti/backend/tag-cancellati/righe?q=milano')
            ->assertJsonPath('matched', 0)
            ->assertJsonCount(0, 'rows');
    }

    public function test_other_documents_have_no_table(): void
    {
        $this->upload('note.txt', 'Solo testo, niente colonne.', 'Note varie');

        $this->get('/documenti/backend/note-varie')->assertInertia(fn (Page $page) => $page->where('document.view', 'text'));
        $this->getJson('/documenti/backend/note-varie/righe')->assertNotFound();
    }

    public function test_the_rows_need_a_login(): void
    {
        $this->upload('tags.csv', "id;name\n1;a\n");
        auth()->logout();

        $this->getJson('/documenti/backend/tag-cancellati/righe')->assertUnauthorized();
    }
}
