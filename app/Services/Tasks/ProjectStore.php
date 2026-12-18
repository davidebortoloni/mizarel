<?php

namespace App\Services\Tasks;

use App\Models\Project;
use App\Models\Scope;
use App\Services\Memory\MemoryStore;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * The projects, for whoever can write: the web pages and the agents go through
 * here. The key never changes, because the tasks are addressed with it
 * (`WEB-12`). A project that ended is archived with its tasks: they can still
 * be read, not changed.
 */
class ProjectStore
{
    public const KEY_PATTERN = '/^[A-Z][A-Z0-9]{1,9}$/';

    public function __construct(private readonly MemoryStore $memory) {}

    /** @return Collection<int, Project> */
    public function list(bool $archived = false): Collection
    {
        return Project::query()
            ->with('scope')
            ->when($archived, fn ($q) => $q->whereNotNull('archived_at'), fn ($q) => $q->whereNull('archived_at'))
            ->withCount(['tasks as open_count' => fn ($q) => $q->whereNull('archived_at')->where('status', '!=', 'done')])
            ->orderBy('name')
            ->get();
    }

    public function find(string $key): Project
    {
        $project = Project::query()->with('scope')->where('key', strtoupper(trim($key)))->first();

        if ($project === null) {
            throw new HttpException(404, __('project not found: :key (the projects: :projects)', [
                'key' => trim($key),
                'projects' => Project::query()->active()->orderBy('key')->pluck('key')->implode(', ') ?: '-',
            ]));
        }

        return $project;
    }

    /**
     * Creates the project, or changes name, description and scope of the one
     * with that key. Fields that are not in `$data` keep their value.
     *
     * @return array{project: Project, created: bool, changed: bool}
     */
    public function save(array $data): array
    {
        $key = strtoupper(trim($this->memory->clean($data['key'] ?? '', 'text')));

        if (preg_match(self::KEY_PATTERN, $key) !== 1) {
            throw new HttpException(422, __('invalid project key: 2 to 10 letters and digits, starting with a letter, for example «WEB»'));
        }

        return DB::transaction(function () use ($data, $key) {
            $project = Project::query()->where('key', $key)->lockForUpdate()->first();

            if ($project?->archived_at !== null) {
                throw $this->archivedError($project);
            }

            $fields = [
                'name' => $this->line($data['name'] ?? $project?->name, 'name', 120),
                'description' => array_key_exists('description', $data) || $project === null
                    ? $this->memory->description($data['description'] ?? null)
                    : $project->description,
                'scope_id' => isset($data['scope']) || $project === null
                    ? $this->memory->scope((string) ($data['scope'] ?? Scope::SHARED))->id
                    : $project->scope_id,
            ];

            if ($project === null) {
                return ['project' => Project::query()->create(['key' => $key, ...$fields])->load('scope'), 'created' => true, 'changed' => true];
            }

            $project->fill($fields);
            $changed = $project->isDirty();
            $project->save();

            return ['project' => $project->load('scope'), 'created' => false, 'changed' => $changed];
        });
    }

    /** @return array{project: Project, changed: bool} */
    public function setArchived(string $key, bool $archived): array
    {
        $project = $this->find($key);

        if (($project->archived_at !== null) === $archived) {
            return ['project' => $project, 'changed' => false];
        }

        $project->update(['archived_at' => $archived ? now() : null]);

        return ['project' => $project, 'changed' => true];
    }

    public function archivedError(Project $project): HttpException
    {
        return new HttpException(409, __('the project :key is archived: restore it first', ['key' => $project->key]));
    }

    /** A required text on one line (the name of a project, the title of a task). */
    public function line(mixed $value, string $field, int $max): string
    {
        $text = trim(preg_replace('/\s+/u', ' ', $this->memory->clean($value, $field)));

        if ($text === '') {
            throw new HttpException(422, __(':field required', ['field' => __($field)]));
        }

        if (mb_strlen($text) > $max) {
            throw new HttpException(422, __(':field too long (at most :max characters)', ['field' => __($field), 'max' => $max]));
        }

        return $text;
    }
}
