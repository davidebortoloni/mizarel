<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\McpUsage;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Measures the text that reaches the agent on /mcp: the instructions at
 * `initialize`, the tool definitions at `tools/list`, the text of every tool
 * answer. Measuring never breaks a call: if anything goes wrong, nothing is
 * counted and the answer goes out as it is.
 */
class MeasureMcpUsage
{
    public function __construct(private readonly McpUsage $usage) {}

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        try {
            $user = $request->user();

            if ($user instanceof User && str_contains((string) $response->headers->get('Content-Type'), 'json')) {
                $this->measure($user, $request->json()->all(), json_decode((string) $response->getContent(), true));
            }
        } catch (Throwable) {
            // the measure is a nice to have, the answer is not
        }

        return $response;
    }

    private function measure(User $user, array $request, mixed $reply): void
    {
        // A batch of JSON-RPC messages is a list; one message is an object.
        $messages = array_is_list($request) ? $request : [$request];
        $replies = is_array($reply) && array_is_list($reply) ? $reply : [$reply];
        $byId = [];

        foreach ($replies as $one) {
            if (is_array($one) && array_key_exists('id', $one)) {
                $byId[(string) $one['id']] = $one['result'] ?? null;
            }
        }

        foreach ($messages as $message) {
            $result = $byId[(string) ($message['id'] ?? '')] ?? null;

            if (! is_array($result)) {
                continue;
            }

            [$tool, $chars] = match ($message['method'] ?? null) {
                'initialize' => ['(istruzioni)', mb_strlen((string) ($result['instructions'] ?? ''))],
                'tools/list' => ['(elenco strumenti)', mb_strlen((string) json_encode($result['tools'] ?? [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES))],
                'tools/call' => [(string) ($message['params']['name'] ?? '?'), $this->text($result)],
                default => [null, 0],
            };

            if ($tool !== null) {
                $this->usage->record($user, $tool, $chars);
            }
        }
    }

    private function text(array $result): int
    {
        return array_sum(array_map(
            fn ($part) => is_array($part) ? mb_strlen((string) ($part['text'] ?? '')) : 0,
            $result['content'] ?? [],
        ));
    }
}
