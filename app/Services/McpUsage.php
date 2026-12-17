<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Counts the text Mizarel sends to the agents, per person, day and tool.
 *
 * It is the part of the agents' tokens Mizarel is responsible for: the
 * instructions at connection, the list of tools, and every tool answer. Each
 * of them then stays in the conversation and is sent again at every step, so
 * the real cost is higher; this is the number to keep small, and the one that
 * says who uses Mizarel and how much.
 */
class McpUsage
{
    /** Italian text with the tokenizers of Claude and GPT: about 3,5 characters per token. */
    public const CHARS_PER_TOKEN = 3.5;

    public function record(User $user, string $tool, int $chars): void
    {
        $key = ['user_id' => $user->id, 'day' => now()->toDateString(), 'tool' => mb_substr($tool, 0, 40)];

        DB::table('mcp_usage')->insertOrIgnore([...$key, 'calls' => 0, 'chars' => 0]);
        DB::table('mcp_usage')->where($key)->update([
            'calls' => DB::raw('calls + 1'),
            'chars' => DB::raw('chars + '.max(0, $chars)),
        ]);
    }

    /**
     * The last days, per person, most active first.
     *
     * @return array{people: list<array{name: string, calls: int, tokens: int, top: ?string}>, calls: int, tokens: int, days: int}
     */
    public function summary(int $days = 7): array
    {
        $rows = DB::table('mcp_usage')
            ->join('users', 'users.id', '=', 'mcp_usage.user_id')
            ->where('day', '>=', now()->subDays($days - 1)->toDateString())
            ->get(['users.name', 'mcp_usage.tool', 'mcp_usage.calls', 'mcp_usage.chars']);

        $people = $rows->groupBy('name')->map(function ($tools, $name) {
            $byTool = $tools->groupBy('tool')->map->sum('chars')->sortDesc();

            return [
                'name' => $name,
                'calls' => (int) $tools->sum('calls'),
                'tokens' => self::tokens((int) $tools->sum('chars')),
                'top' => $byTool->keys()->first(),
            ];
        })->sortByDesc('tokens')->values()->all();

        return [
            'people' => $people,
            'calls' => (int) $rows->sum('calls'),
            'tokens' => self::tokens((int) $rows->sum('chars')),
            'days' => $days,
        ];
    }

    public static function tokens(int $chars): int
    {
        return (int) ceil($chars / self::CHARS_PER_TOKEN);
    }
}
