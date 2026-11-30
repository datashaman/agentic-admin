<?php

declare(strict_types=1);

namespace Datashaman\AgenticAdmin;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use JsonException;
use stdClass;

final readonly class ViewNotes
{
    public function __construct(private SavedViews $savedViews) {}

    public function canReview(): bool
    {
        return Gate::has('review-view-notes') && Gate::allows('review-view-notes');
    }

    public function snapshot(Authenticatable $operator, array $origin, ?array $workspace, ?array $outcome): string
    {
        return Crypt::encryptString(json_encode([
            'operator' => $this->savedViews->operatorKey($operator),
            'task' => $origin['task'] ?? null,
            'saved_view_name' => $origin['saved_view_name'] ?? null,
            'definition' => $workspace['definition'] ?? null,
            'page' => $workspace['page'] ?? null,
            'selected_record' => $workspace['selected'] ?? null,
            'outcome' => $outcome,
        ], JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION));
    }

    public function origin(Authenticatable $operator, ?string $snapshot): array
    {
        return $snapshot === null ? [] : Arr::only($this->context($operator, $snapshot), ['task', 'saved_view_name']);
    }

    public function record(Authenticatable $operator, string $snapshot, string $note): void
    {
        $context = $this->context($operator, $snapshot);

        DB::table('agentic_admin_view_notes')->insert([
            'operator' => $context['operator'],
            'payload' => Crypt::encryptString(json_encode(
                ['note' => $note] + Arr::except($context, ['operator']),
                JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION,
            )),
            'created_at' => now(),
        ]);
    }

    public function recent(): Paginator
    {
        return DB::table('agentic_admin_view_notes')
            ->orderByDesc('created_at')->orderByDesc('id')
            ->simplePaginate(25)
            ->through(static function (stdClass $note): stdClass {
                $note->payload = json_decode(Crypt::decryptString($note->payload), true, flags: JSON_THROW_ON_ERROR);

                return $note;
            });
    }

    private function context(Authenticatable $operator, string $snapshot): array
    {
        try {
            $context = json_decode(Crypt::decryptString($snapshot), true, flags: JSON_THROW_ON_ERROR);
        } catch (DecryptException|JsonException) {
            abort(422, 'Open the View again before leaving a note.');
        }

        abort_unless(($context['operator'] ?? null) === $this->savedViews->operatorKey($operator), 404);

        return $context;
    }
}
