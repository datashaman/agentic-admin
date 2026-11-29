<?php

declare(strict_types=1);

namespace Datashaman\AgenticAdmin;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use stdClass;

final class SavedViews
{
    public function taskKey(string $task): string
    {
        // shortcut: reuse an exact normalized task, add semantic matching if operators need paraphrases.
        return hash_hmac('sha256', Str::lower(Str::squish($task)), (string) config('app.key'));
    }

    /** @return Collection<int, stdClass> */
    public function matches(Authenticatable $operator, string $taskKey, ?string $id = null): Collection
    {
        $query = DB::table('agentic_admin_saved_views')
            ->where('operator', $this->operatorKey($operator))
            ->where('task_key', $taskKey)
            ->orderBy('name')
            ->orderBy('id');

        if ($id !== null) {
            $query->where('id', $id);
        }

        return $query->get(['id', 'name', 'definition']);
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

        try {
            $task = json_decode(Crypt::decryptString($token), true, flags: JSON_THROW_ON_ERROR);
        } catch (DecryptException|\JsonException) {
            throw ValidationException::withMessages(['view_task' => 'Start a fresh task before saving its View.']);
        }

        if (($task['operator'] ?? null) !== $this->operatorKey($operator)
            || !is_string($task['task_key'] ?? null)
            || array_diff_key($task, ['operator' => true, 'task_key' => true]) !== []) {
            throw ValidationException::withMessages(['view_task' => 'Start a fresh task before saving its View.']);
        }

        return Crypt::encryptString(json_encode($task + [
            'definition' => $definition,
            'name' => mb_substr($name, 0, 120),
        ], JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION));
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

        try {
            DB::transaction(function () use ($id, $name, $data): void {
                $claimed = $this->invocation($id)->whereNotNull('view_suggestion')->update(['view_suggestion' => null]);
                abort_unless($claimed === 1, 404);

                if ($name === null) {
                    return;
                }

                DB::table('agentic_admin_saved_views')->insert([
                    'id' => $id,
                    'operator' => $data['operator'],
                    'task_key' => $data['task_key'],
                    'name' => $name,
                    'definition' => Crypt::encryptString(json_encode(
                        $data['definition'],
                        JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION,
                    )),
                ]);
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['name' => 'Choose a distinct View name for this task.']);
        }
    }

    public function definition(stdClass $savedView): array
    {
        return json_decode(Crypt::decryptString($savedView->definition), true, flags: JSON_THROW_ON_ERROR);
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
        return hash('sha256', $operator::class.':'.$operator->getAuthIdentifier());
    }
}
