<?php

namespace App\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('project_save')]
#[Description('Creates a Mizarel project (a piece of work with its board of tasks), or changes the one with that key. With archived=true a finished project is archived with its tasks. A project is not a scope: it points to the scope whose memory it uses.')]
class ProjectSaveTool extends TaskTool
{
    protected const WRITES = true;

    public function handle(Request $request): Response
    {
        $validated = $request->validate([
            'key' => ['required', 'string', 'max:20'],
            'name' => ['nullable', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:300'],
            'scope' => ['nullable', 'string', 'max:40'],
            'archived' => ['nullable', 'boolean'],
        ]);

        return $this->safely(function () use ($validated) {
            $archived = $validated['archived'] ?? null;
            $fields = array_filter(array_diff_key($validated, ['archived' => true]), fn ($value) => $value !== null);
            $done = [];

            if ($archived === false && $this->projects->setArchived($validated['key'], false)['changed']) {
                $done[] = 'Restored';
            }

            if (count($fields) > 1 || $archived === null) {
                $result = $this->projects->save($fields);
                $done[] = $result['created'] ? 'Created' : ($result['changed'] ? 'Updated' : 'No changes');
            }

            if ($archived === true) {
                $done[] = $this->projects->setArchived($validated['key'], true)['changed'] ? 'Archived' : 'Already archived';
            }

            return Response::text(($done === [] ? 'No changes' : implode(', ', $done)).': '.$this->projectLine($this->projects->find($validated['key'])));
        });
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'key' => $schema->string()->description('The short key of the project, 2 to 10 letters and digits: it is in the address of its tasks (WEB gives WEB-12) and cannot be changed.')->required(),
            'name' => $schema->string()->description('The name. Required for a new project.'),
            'description' => $schema->string()->description("One line saying what the project is for. Required for a new project. {$this->language()}"),
            'scope' => $schema->string()->description('The memory scope it uses. For a new project, if left out: «general».'),
            'archived' => $schema->boolean()->description('true to archive the project, false to restore it.'),
        ];
    }
}
