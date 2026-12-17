<?php

namespace App\Mcp\Tools;

use App\Services\Memory\MemoryContext;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('memory_context')]
#[Description('Il punto di partenza di Mizarel, la memoria comune del team di sviluppo: come funziona, le voci da sapere sempre e l\'indice delle voci e dei documenti dell\'ambito (gli altri ambiti solo contati). Chiamalo una volta all\'inizio di una conversazione di lavoro, con l\'ambito del progetto (per esempio backend, media, frontend) se lo conosci.')]
#[IsReadOnly]
class MemoryContextTool extends MizarelTool
{
    public function handle(Request $request, MemoryContext $context): Response
    {
        $validated = $request->validate(['scope' => ['nullable', 'string', 'max:40']]);

        return $this->safely(function () use ($validated, $context, $request) {
            $scope = $validated['scope'] ?? null;

            if ($scope !== null && $scope !== '') {
                $this->store->scope($scope);
            }

            return Response::text($context->build(MemoryContext::DEFAULT_BUDGET, $scope ?: null, $request->user()));
        });
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'scope' => $schema->string()->description('L\'ambito del progetto su cui si lavora (per esempio «backend»): indice completo di quello e di «comune». Vuoto: tutto finché ci sta.'),
        ];
    }
}
