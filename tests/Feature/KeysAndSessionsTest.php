<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Inertia\Testing\AssertableInertia as Page;
use Tests\TestCase;

/** Personal keys expire; a new password logs out the other sessions of the person. */
class KeysAndSessionsTest extends TestCase
{
    use RefreshDatabase;

    private const INITIALIZE = ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize', 'params' => [
        'protocolVersion' => '2025-06-18', 'capabilities' => [], 'clientInfo' => ['name' => 'test', 'version' => '1'],
    ]];

    private const EMAIL = 'anna@example.test';

    private const PASSWORD = 'the-old-password';

    public function test_a_new_key_expires_after_the_configured_days(): void
    {
        $this->freezeSecond();
        $user = User::factory()->create();

        $this->actingAs($user)->post('/connect/key')->assertRedirect('/connect');
        $key = $user->tokens()->first();
        $this->assertSame(now()->addDays(365)->toDateTimeString(), $key->expires_at->toDateTimeString());
        $this->actingAs($user)->get('/connect')->assertInertia(fn (Page $page) => $page
            ->where('existing.expiresAt', $key->expires_at->toIso8601String()));

        config(['mizarel.key_days' => 0]);
        $this->actingAs($user)->post('/connect/key')->assertRedirect('/connect');
        $this->assertNull($user->tokens()->first()->expires_at);
        $this->actingAs($user)->get('/connect')->assertInertia(fn (Page $page) => $page->where('existing.expiresAt', null));
    }

    public function test_an_expired_key_gets_the_same_401_as_a_wrong_one(): void
    {
        $user = User::factory()->create();
        $valid = $user->createToken('agent', [User::MCP_ABILITY], now()->addDay())->plainTextToken;
        $expired = $user->createToken('agent', [User::MCP_ABILITY], now()->subMinute())->plainTextToken;

        $this->postJson('/mcp', self::INITIALIZE, ['Authorization' => "Bearer {$valid}"])->assertOk();
        $this->app['auth']->forgetGuards();
        $wrong = $this->postJson('/mcp', self::INITIALIZE, ['Authorization' => 'Bearer not-a-key'])->assertUnauthorized();
        $this->app['auth']->forgetGuards();
        $old = $this->postJson('/mcp', self::INITIALIZE, ['Authorization' => "Bearer {$expired}"])->assertUnauthorized();

        $this->assertSame($wrong->getContent(), $old->getContent());
        $this->assertSame($wrong->headers->get('WWW-Authenticate'), $old->headers->get('WWW-Authenticate'));
    }

    public function test_expired_keys_are_pruned_every_day(): void
    {
        $this->app->make(ConsoleKernel::class)->bootstrap();
        $commands = collect($this->app->make(Schedule::class)->events())->pluck('command')->implode("\n");

        $this->assertStringContainsString('sanctum:prune-expired --hours=720', $commands);
    }

    public function test_changing_the_password_logs_out_the_other_sessions_and_keeps_this_one(): void
    {
        $user = User::factory()->create(['email' => self::EMAIL, 'password' => self::PASSWORD]);

        // Another browser, and another device with only a «remember me» cookie: both work.
        $otherSession = $this->logIn();
        $otherCookie = $this->logInRemembered();
        $this->assertSignedIn($otherSession, null);
        $this->assertSignedIn([], $otherCookie);

        // This browser (with «remember me» too) changes the password.
        $this->withCookie($this->recaller(), $this->logInRemembered());
        $response = $this->put('/account/password', [
            'current_password' => self::PASSWORD, 'password' => 'the-new-password', 'password_confirmation' => 'the-new-password',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($user);
        $session = session()->all();
        $cookie = $response->getCookie($this->recaller())?->getValue();
        $this->assertNotNull($cookie, 'this device gets a new «remember me» cookie');

        $this->assertSignedIn($session, null);
        $this->assertSignedIn([], $cookie);
        $this->assertSignedOut($otherSession, null);
        $this->assertSignedOut([], $otherCookie);
    }

    public function test_accepting_an_invitation_logs_out_the_other_sessions(): void
    {
        $user = User::factory()->create(['email' => self::EMAIL, 'password' => self::PASSWORD]);
        $otherSession = $this->logIn();
        $otherCookie = $this->logInRemembered();

        // She forgot the password: an admin invites her again, she picks a new one.
        $token = basename($user->invite());
        $this->newBrowser();
        $this->post("/invite/{$token}", ['password' => 'the-new-password', 'password_confirmation' => 'the-new-password'])->assertRedirect('/connect');
        $this->assertAuthenticatedAs($user);
        $this->assertSignedIn(session()->all(), null);

        $this->assertSignedOut($otherSession, null);
        $this->assertSignedOut([], $otherCookie);
    }

    /** A new browser logs in: its session. */
    private function logIn(): array
    {
        $this->newBrowser();
        $this->post('/login', ['email' => self::EMAIL, 'password' => self::PASSWORD])->assertRedirect()->assertSessionHasNoErrors();

        return session()->all();
    }

    /** A new browser logs in with «remember me»: its cookie. */
    private function logInRemembered(): string
    {
        $this->newBrowser();

        return $this->post('/login', ['email' => self::EMAIL, 'password' => self::PASSWORD, 'remember' => 1])
            ->assertRedirect()->assertSessionHasNoErrors()
            ->getCookie($this->recaller())->getValue();
    }

    private function assertSignedIn(array $session, ?string $cookie): void
    {
        $this->asBrowser($session, $cookie)->get('/account')->assertOk();
        $this->assertAuthenticated();
    }

    private function assertSignedOut(array $session, ?string $cookie): void
    {
        $this->asBrowser($session, $cookie)->get('/account')->assertRedirect('/login');
        $this->assertGuest();
    }

    /** The next request comes from a browser with this session and this «remember me» cookie. */
    private function asBrowser(array $session, ?string $cookie): static
    {
        $this->newBrowser();
        $this->withSession($session);

        return $cookie === null ? $this : $this->withCookie($this->recaller(), $cookie);
    }

    /** No session, no cookies, no user kept by the guards. */
    private function newBrowser(): void
    {
        $this->flushSession();
        $this->defaultCookies = [];
        $this->app['cookie']->flushQueuedCookies();
        $this->app['auth']->forgetGuards();
    }

    private function recaller(): string
    {
        return Auth::guard('web')->getRecallerName();
    }
}
