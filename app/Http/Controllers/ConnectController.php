<?php

namespace App\Http\Controllers;

use App\Mcp\Servers\MizarelServer;
use App\Models\User;
use App\Support\Present;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * «Connect your agent»: the personal key and what to paste in Cursor and
 * Claude. One key per person: making a new one revokes the old, so a lost key
 * is fixed by making another. The new key is shown once, right after. It
 * expires after `mizarel.key_days` days (Sanctum refuses it from then on).
 */
class ConnectController extends Controller
{
    public const TOKEN_NAME = 'agent';

    public function show(Request $request): Response
    {
        $existing = $request->user()->tokens()->where('name', self::TOKEN_NAME)->latest()->first();

        return Inertia::render('Connect', [
            'url' => url('/mcp'),
            'tools' => MizarelServer::toolCounts(),
            'token' => $request->session()->get('new_token'),
            'existing' => $existing ? [
                'createdAt' => Present::date($existing->created_at),
                'lastUsedAt' => Present::date($existing->last_used_at),
                'expiresAt' => Present::date($existing->expires_at),
            ] : null,
        ]);
    }

    public function token(Request $request): RedirectResponse
    {
        $user = $request->user();
        $user->tokens()->where('name', self::TOKEN_NAME)->delete();
        $days = (int) config('mizarel.key_days');
        $token = $user->createToken(self::TOKEN_NAME, [User::MCP_ABILITY], $days > 0 ? now()->addDays($days) : null)->plainTextToken;

        return redirect()->route('connect')->with('new_token', $token);
    }

    public function revoke(Request $request): RedirectResponse
    {
        $request->user()->tokens()->where('name', self::TOKEN_NAME)->delete();

        return redirect()->route('connect')->with('status', __('Key revoked: your agent cannot connect until you create a new one.'));
    }
}
