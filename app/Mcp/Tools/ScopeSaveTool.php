<?php

namespace App\Mcp\Tools;

use App\Services\Memory\ScopeStore;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('scope_save')]
#[Description('Crea un ambito di Mizarel, o ne cambia nome, descrizione, ordine e ambito padre; con remove=true toglie un ambito vuoto. I sottoambiti hanno un livello solo: il padre (per esempio «platform») tiene quello che vale per tutti i suoi sottoambiti (backend, importer…), e cercando nel padre si trovano anche le loro voci. La chiave non si cambia (è negli indirizzi): per rinominare un ambito se ne crea uno nuovo, ci si spostano le voci con memory_write e move_to, poi si toglie quello vuoto.')]
class ScopeSaveTool extends MizarelTool
{
    protected const WRITES = true;

    public function handle(Request $request, ScopeStore $scopes): Response
    {
        $validated = $request->validate([
            'key' => ['required', 'string', 'max:40'],
            'name' => ['nullable', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:300'],
            'position' => ['nullable', 'integer'],
            'parent' => ['nullable', 'string', 'max:40'],
            'remove' => ['nullable', 'boolean'],
        ]);

        return $this->safely(function () use ($validated, $scopes) {
            if (! empty($validated['remove'])) {
                $scope = $scopes->remove($validated['key']);

                return Response::text("Ambito {$scope->key} tolto.");
            }

            // `parent` given empty takes the scope back to the top; left out, it stays where it is.
            $result = $scopes->save(array_filter($validated, fn ($value, $field) => $value !== null || $field === 'parent' && array_key_exists('parent', $validated), ARRAY_FILTER_USE_BOTH));
            $scope = $result['scope']->load('parent');
            $what = $result['created'] ? 'Creato' : ($result['changed'] ? 'Aggiornato' : 'Nessuna modifica');
            $under = $scope->parent ? " sotto {$scope->parent->key}" : '';

            return Response::text("{$what}: ambito {$scope->key}{$under} («{$scope->name}»): {$scope->description}");
        });
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'key' => $schema->string()->description('La chiave dell\'ambito: minuscole, cifre e trattini, per esempio «shop».')->required(),
            'name' => $schema->string()->description('Il nome leggibile. Obbligatorio per un ambito nuovo.'),
            'description' => $schema->string()->description('Una riga che dice cosa ci va. Obbligatoria per un ambito nuovo.'),
            'position' => $schema->integer()->description('L\'ordine negli elenchi (più basso, più in alto).'),
            'parent' => $schema->string()->description('La chiave dell\'ambito padre, per farne un sottoambito (un livello solo). Vuoto: torna ambito principale. Non indicato: resta dov\'è.'),
            'remove' => $schema->boolean()->description('true per togliere l\'ambito: solo se è vuoto e senza sottoambiti.'),
        ];
    }
}
