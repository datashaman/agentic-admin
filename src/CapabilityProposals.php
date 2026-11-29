<?php

declare(strict_types=1);

namespace Datashaman\AgenticAdmin;

use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use stdClass;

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
            !self::isShipped($gap['kind'], $gap['capability'], $catalog)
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

    public function recent(array $catalog = []): Paginator
    {
        $groups = DB::table('capability_proposals')
            ->selectRaw('MAX(id) AS latest_id, COUNT(*) AS request_count')
            ->groupBy('kind', 'capability');

        return DB::table('capability_proposals as proposal')
            ->joinSub($groups, 'grouped', 'grouped.latest_id', '=', 'proposal.id')
            ->whereNull('proposal.dismissed_at')
            ->orderByDesc('proposal.id')
            ->simplePaginate(25, ['proposal.*', 'grouped.request_count'])
            ->through(static function (stdClass $proposal) use ($catalog): stdClass {
                $proposal->shipped = self::isShipped($proposal->kind, $proposal->capability, $catalog);

                return $proposal;
            });
    }

    public function dismiss(int $id): void
    {
        // Dismiss the displayed request so a newer request still appears.
        DB::table('capability_proposals')->where('id', $id)->whereNull('dismissed_at')
            ->update(['dismissed_at' => now()]);
    }

    private static function isShipped(string $kind, string $capability, array $catalog): bool
    {
        $group = self::CATALOG_GROUPS[$kind] ?? null;

        return $group !== null && isset($catalog[$group][$capability]);
    }
}
