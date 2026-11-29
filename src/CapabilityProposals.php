<?php

declare(strict_types=1);

namespace Datashaman\AgenticAdmin;

use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

final class CapabilityProposals
{
    private const CATALOG_GROUPS = ['query' => 'queries', 'action' => 'actions', 'component' => 'components'];

    /** @var array<string, array{kind: string, capability: string, task_summary: string, enables: string}> */
    private array $disclosures = [];

    public function register(string $kind, string $capability, string $taskSummary, string $enables): void
    {
        if (!isset(self::CATALOG_GROUPS[$kind])) {
            throw new InvalidArgumentException('A Capability Proposal must describe a Query, Action, or Component.');
        }

        $this->disclosures[$kind.':'.$capability] = [
            'kind' => $kind,
            'capability' => $capability,
            'task_summary' => $taskSummary,
            'enables' => $enables,
        ];
    }

    /** @return array<string, array{kind: string, capability: string, task_summary: string, enables: string}> */
    public function candidates(array $catalog): array
    {
        return array_filter($this->disclosures, static fn (array $gap): bool =>
            !isset($catalog[self::CATALOG_GROUPS[$gap['kind']]][$gap['capability']])
        );
    }

    public function record(mixed $key, array $catalog): bool
    {
        $proposal = is_string($key) ? ($this->candidates($catalog)[$key] ?? null) : null;

        if ($proposal === null) {
            return false;
        }

        DB::table('capability_proposals')->insert($proposal + ['created_at' => now()]);

        return true;
    }

    public function recent(): Paginator
    {
        return DB::table('capability_proposals')->orderByDesc('id')->simplePaginate(25);
    }
}
