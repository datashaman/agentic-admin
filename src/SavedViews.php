<?php

declare(strict_types=1);

namespace Datashaman\AgenticAdmin;

use Closure;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use stdClass;

final class SavedViews
{
    /** @var (Closure(Authenticatable): string)|null */
    private ?Closure $identifyOperator = null;

    /** @var (Closure(Authenticatable, array, array): bool)|null */
    private ?Closure $authorizeDisclosure = null;

    /** @param  Closure(Authenticatable): string  $identify */
    public function identifyOperatorsUsing(Closure $identify): void
    {
        $this->identifyOperator = $identify;
    }

    /** @param  Closure(Authenticatable, array{id: string, owner: string, name: string}, array): bool  $authorize */
    public function authorizeDisclosureUsing(Closure $authorize): void
    {
        $this->authorizeDisclosure = $authorize;
    }

    public function taskKey(string $task): string
    {
        // shortcut: reuse an exact normalized task, add semantic matching if operators need paraphrases.
        return hash_hmac('sha256', Str::lower(Str::squish($task)), (string) config('app.key'));
    }

    /** @return Collection<int, stdClass> */
    public function matches(Authenticatable $operator, string $taskKey, ?string $id = null): Collection
    {
        $query = $this->viewsFor($operator)->where('task_key', $taskKey);

        if ($id !== null) {
            $query->where('id', $id);
        }

        return $query->get(['id', 'operator', 'task_key', 'name', 'definition']);
    }

    public function ownedViews(Authenticatable $operator): Paginator
    {
        return $this->viewsFor($operator)->simplePaginate(25, ['id', 'name']);
    }

    public function find(string $id): stdClass
    {
        $saved = DB::table('agentic_admin_saved_views')->where('id', $id)->first();
        abort_if($saved === null, 404);

        return $saved;
    }

    public function owns(Authenticatable $operator, stdClass $saved): bool
    {
        return $saved->operator === $this->operatorKey($operator);
    }

    public function allowsDisclosure(string $ability, Authenticatable $operator, stdClass $saved, array $definition): bool
    {
        $gates = Gate::forUser($operator);
        $view = ['id' => $saved->id, 'owner' => $saved->operator, 'name' => $saved->name];

        // A global Gate override must not waive content disclosure checks.
        return $this->authorizeDisclosure !== null
            && $gates->has($ability)
            && $gates->allows($ability, [$view])
            && ($this->authorizeDisclosure)($operator, $view, $definition);
    }

    public function taskToken(Authenticatable $operator, string $taskKey): string
    {
        return Crypt::encryptString(json_encode([
            'operator' => $this->operatorKey($operator),
            'task_key' => $taskKey,
        ], JSON_THROW_ON_ERROR));
    }

    public function snapshot(Authenticatable $operator, ?string $token, array $definition, string $name): ?string
    {
        if ($token === null) {
            return null;
        }

        return Crypt::encryptString(json_encode($this->taskFor($operator, $token) + [
            'definition' => $definition,
            'name' => mb_substr($name, 0, 120),
        ], JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION));
    }

    public function saveCurrent(Authenticatable $operator, string $token, array $definition, string $name): string
    {
        $id = (string) Str::uuid();
        $this->insert($id, $this->taskFor($operator, $token), $definition, $name);

        return $id;
    }

    /** @return array{id: string, name: string}|null */
    public function offer(Authenticatable $operator, string $id, ?string $snapshot): ?array
    {
        if ($snapshot === null) {
            return null;
        }

        $data = $this->snapshotFor($operator, $snapshot);
        $this->invocation($id)->update(['view_suggestion' => $snapshot]);

        return ['id' => $id, 'name' => $data['name']];
    }

    /** @return array{id: string, name: string}|null */
    public function pending(Authenticatable $operator, mixed $id): ?array
    {
        if (!is_string($id) || !Str::isUuid($id)) {
            return null;
        }

        $snapshot = $this->invocation($id)->value('view_suggestion');

        return $snapshot === null ? null : ['id' => $id, 'name' => $this->snapshotFor($operator, $snapshot)['name']];
    }

    public function respond(Authenticatable $operator, string $id, ?string $name): void
    {
        $snapshot = $this->invocation($id)->value('view_suggestion');
        abort_if($snapshot === null, 404);
        $data = $this->snapshotFor($operator, $snapshot);

        DB::transaction(function () use ($id, $name, $data): void {
            $claimed = $this->invocation($id)->whereNotNull('view_suggestion')->update(['view_suggestion' => null]);
            abort_unless($claimed === 1, 404);

            if ($name !== null) {
                $this->insert($id, $data, $data['definition'], $name);
            }
        });
    }

    public function definition(stdClass $savedView): array
    {
        return json_decode(Crypt::decryptString($savedView->definition), true, flags: JSON_THROW_ON_ERROR);
    }

    private function viewsFor(Authenticatable $operator): Builder
    {
        return DB::table('agentic_admin_saved_views')
            ->where('operator', $this->operatorKey($operator))
            ->orderBy('name')
            ->orderBy('id');
    }

    private function insert(string $id, array $task, array $definition, string $name): void
    {
        try {
            DB::table('agentic_admin_saved_views')->insert([
                'id' => $id,
                'operator' => $task['operator'],
                'task_key' => $task['task_key'],
                'name' => $name,
                'definition' => Crypt::encryptString(json_encode($definition, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION)),
            ]);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['name' => 'Choose a distinct View name for this task.']);
        }
    }

    /** @return array{operator: string, task_key: string} */
    private function taskFor(Authenticatable $operator, string $token): array
    {
        try {
            $task = json_decode(Crypt::decryptString($token), true, flags: JSON_THROW_ON_ERROR);
        } catch (DecryptException|\JsonException) {
            throw ValidationException::withMessages(['view_task' => 'Start a fresh task before saving its View.']);
        }

        if (!is_array($task)
            || ($task['operator'] ?? null) !== $this->operatorKey($operator)
            || !is_string($task['task_key'] ?? null)
            || array_diff_key($task, ['operator' => true, 'task_key' => true]) !== []) {
            throw ValidationException::withMessages(['view_task' => 'Start a fresh task before saving its View.']);
        }

        return $task;
    }

    private function invocation(string $id): Builder
    {
        return DB::table('agentic_admin_invocations')->useWritePdo()->where('id', $id)->whereNotNull('consumed_at');
    }

    private function snapshotFor(Authenticatable $operator, string $snapshot): array
    {
        $data = json_decode(Crypt::decryptString($snapshot), true, flags: JSON_THROW_ON_ERROR);
        abort_unless($data['operator'] === $this->operatorKey($operator), 404);

        return $data;
    }

    private function operatorKey(Authenticatable $operator): string
    {
        $identity = $this->identifyOperator === null
            ? $operator::class.':'.$operator->getAuthIdentifier()
            : ($this->identifyOperator)($operator);

        return hash('sha256', $identity);
    }
}
