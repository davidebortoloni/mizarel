<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\Present;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * «Collega il tuo agente»: the personal key and what to paste in Cursor and
 * Claude. One key per person: making a new one revokes the old, so a lost key
 * is fixed by making another. The new key is shown once, right after.
 */
class ConnectController extends Controller
{
    public const TOKEN_NAME = 'agente';

    public function show(Request $request): Response
    {
        $existing = $request->user()->tokens()->where('name', self::TOKEN_NAME)->latest()->first();

        return Inertia::render('Connect', [
            'url' => url('/mcp'),
            'token' => $request->session()->get('new_token'),
            'existing' => $existing ? [
                'createdAt' => Present::date($existing->created_at),
                'lastUsedAt' => Present::date($existing->last_used_at),
            ] : null,
        ]);
    }

    public function token(Request $request): RedirectResponse
    {
        $user = $request->user();
        $user->tokens()->where('name', self::TOKEN_NAME)->delete();
        $token = $user->createToken(self::TOKEN_NAME, [User::MCP_ABILITY])->plainTextToken;

        return redirect()->route('connect')->with('new_token', $token);
    }

    public function revoke(Request $request): RedirectResponse
    {
        $request->user()->tokens()->where('name', self::TOKEN_NAME)->delete();

        return redirect()->route('connect')->with('status', 'Chiave revocata: il tuo agente non si collega più finché non ne crei una nuova.');
    }
}
