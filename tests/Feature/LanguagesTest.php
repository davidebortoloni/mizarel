<?php

namespace Tests\Feature;

use App\Mcp\Servers\MizarelServer;
use App\Mcp\Tools\MemoryContextTool;
use App\Models\Setting;
use App\Models\User;
use App\Services\Memory\MemoryContext;
use App\Support\Locales;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Page;
use Tests\TestCase;

/**
 * The languages: each person reads the interface in their own (or their
 * browser's), the memory has one language for the whole team chosen by an admin,
 * and the agents are told both.
 */
class LanguagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_pages_speak_the_language_of_the_person_then_of_the_browser_then_english(): void
    {
        $italian = User::factory()->create(['locale' => 'it']);

        $this->actingAs($italian)->get('/')->assertOk()->assertInertia(fn (Page $page) => $page
            ->where('locale', 'it')
            ->where('auth.user.locale', 'it')
            ->where('translations', fn ($translations) => count($translations) > 0)
            ->where('translations.Save', 'Salva')
            ->has('locales', count(Locales::SUPPORTED)));

        // The person's choice wins over the browser.
        $this->actingAs($italian)->withHeader('Accept-Language', 'de-DE,de;q=0.9')->get('/')
            ->assertInertia(fn (Page $page) => $page->where('locale', 'it'));

        $nobody = User::factory()->create(['locale' => null]);

        $this->actingAs($nobody)->withHeader('Accept-Language', 'de-DE,de;q=0.9')->get('/')
            ->assertInertia(fn (Page $page) => $page->where('locale', 'de')->where('auth.user.locale', null));

        // The first supported language of the browser, then English with no translations to load.
        $this->actingAs($nobody)->withHeader('Accept-Language', 'pt-BR,pt;q=0.9,fr;q=0.8')->get('/')
            ->assertInertia(fn (Page $page) => $page->where('locale', 'fr'));

        $this->actingAs($nobody)->withHeader('Accept-Language', 'ja-JP,ja;q=0.9')->get('/')
            ->assertInertia(fn (Page $page) => $page->where('locale', 'en')->where('translations', []));
    }

    public function test_a_person_saves_their_language_and_can_go_back_to_the_browser_one(): void
    {
        $user = User::factory()->create(['locale' => null]);

        $this->actingAs($user)->from('/account')->put('/account/locale', ['locale' => 'fr'])
            ->assertRedirect('/account')
            ->assertSessionHasNoErrors();
        $this->assertSame('fr', $user->refresh()->locale);

        $this->actingAs($user)->get('/account')->assertInertia(fn (Page $page) => $page->where('locale', 'fr'));

        $this->actingAs($user)->from('/account')->put('/account/locale', ['locale' => null])->assertRedirect('/account');
        $this->assertNull($user->refresh()->locale);

        $this->actingAs($user)->from('/account')->put('/account/locale', ['locale' => 'xx'])->assertSessionHasErrors('locale');
        $this->assertNull($user->refresh()->locale);
    }

    public function test_a_guest_picks_the_language_on_the_login_page(): void
    {
        $this->from('/login')->post('/locale', ['locale' => 'it'])
            ->assertRedirect('/login')
            ->assertCookie('locale', 'it');

        $this->withCookie('locale', 'it')->withHeader('Accept-Language', 'de-DE,de;q=0.9')->get('/login')
            ->assertOk()
            ->assertInertia(fn (Page $page) => $page
                ->component('auth/Login')
                ->where('locale', 'it')
                ->where('translations.Save', 'Salva'));

        $this->from('/login')->post('/locale', ['locale' => 'xx'])->assertSessionHasErrors('locale')->assertCookieMissing('locale');
    }

    public function test_only_an_admin_chooses_the_language_of_the_memory_and_the_agents_are_told(): void
    {
        $writer = User::factory()->create(['role' => 'writer', 'locale' => null]);
        $admin = User::factory()->create(['role' => 'admin']);

        $this->assertSame('en', Locales::memory());
        $this->assertStringContainsString('The memory is written in English.', app(MemoryContext::class)->build());

        $this->actingAs($writer)->put('/admin/settings', ['memory_language' => 'de'])->assertForbidden();
        $this->assertSame('en', Locales::memory());

        $this->actingAs($admin)->from('/account')->put('/admin/settings', ['memory_language' => 'xx'])->assertSessionHasErrors('memory_language');
        $this->assertSame('en', Locales::memory());

        $this->actingAs($admin)->from('/account')->put('/admin/settings', ['memory_language' => 'de'])
            ->assertRedirect('/account')
            ->assertSessionHasNoErrors();
        $this->assertSame('de', Setting::query()->find('memory_language')->value);
        $this->assertSame('de', Locales::memory());

        MizarelServer::actingAs($writer)->tool(MemoryContextTool::class)
            ->assertOk()
            ->assertSee(['The memory is written in German.', 'Write every entry, document, project, task and note in German', 'use the language your person talks to you in'])
            ->assertDontSee('Your person reads');

        $italian = User::factory()->create(['role' => 'writer', 'locale' => 'it']);

        MizarelServer::actingAs($italian)->tool(MemoryContextTool::class)
            ->assertOk()
            ->assertSee(['The memory is written in German.', 'Your person reads Italian: when you report what the memory says, report it in Italian.']);

        // The text for the agents stays in English whatever the person reads.
        $this->assertStringContainsString('# Mizarel, the shared memory of the team', app(MemoryContext::class)->build(user: $italian));
    }

    public function test_english_gets_an_empty_object_of_translations_not_a_list(): void
    {
        // A JSON list would make t('entries') return Array.prototype.entries in the browser.
        $user = User::factory()->create(['locale' => 'en']);

        $html = $this->actingAs($user)->get('/')->assertOk()->getContent();

        $this->assertStringContainsString('"translations":{}', $html);
        $this->assertStringContainsString('<html lang="en"', $html);

        $italian = User::factory()->create(['locale' => 'it']);
        $this->assertStringContainsString('<html lang="it"', $this->actingAs($italian)->get('/')->getContent());
    }

    public function test_every_language_translates_every_text_of_the_interface(): void
    {
        $this->artisan('mizarel:check-translations')->assertExitCode(0);
    }
}
