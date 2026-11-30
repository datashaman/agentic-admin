<?php

declare(strict_types=1);

namespace ReviewQueue;

use Datashaman\AgenticAdmin\Action;
use Datashaman\AgenticAdmin\Agent;
use Datashaman\AgenticAdmin\CapabilityProposals;
use Datashaman\AgenticAdmin\Catalog;
use Datashaman\AgenticAdmin\Component;
use Datashaman\AgenticAdmin\Query;
use Datashaman\AgenticAdmin\Resource;
use Datashaman\AgenticAdmin\SavedViews;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rule;

final class ReviewQueueServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(Agent::class, ReviewQueueAgent::class);
    }

    private function registerProposalDisclosures(CapabilityProposals $proposals): void
    {
        $proposals->register(
            'query',
            'review-count-by-status',
            'The Operator wants an overview of review workload by status.',
            'Count reviews by status within the Operator’s current record access.',
        );
        $proposals->register(
            'action',
            'assign-review',
            'The Operator wants to hand off a review.',
            'Assign a review to another Operator under the app’s authorization rules.',
        );
        $proposals->register(
            'component',
            'review-timeline',
            'The Operator wants to see the history of a review.',
            'Show review events in order using authorized data.',
        );
    }

    public function boot(Catalog $catalog, SavedViews $savedViews): void
    {
        Gate::define('review-capability-proposals', static fn (Authenticatable $user): bool =>
            $user instanceof Operator && $user->can_review_capability_proposals
        );
        Gate::define('review-view-notes', static fn (Authenticatable $user): bool =>
            $user instanceof Operator && $user->supervisor
        );
        Gate::define('share-saved-view', static fn (Operator $operator): bool => $operator->supervisor === true);
        Gate::define('open-shared-saved-view', static fn (Operator $operator): bool => $operator->team === 'Operations');
        $savedViews->authorizeDisclosureUsing(static fn (Operator $operator, array $view, array $definition): bool =>
            $view['name'] === 'Review queue'
            && $definition['query'] === 'review-queue'
            && array_diff_key($definition['inputs'], ['status' => true, 'team' => true]) === []
            && in_array($definition['inputs']['status'] ?? null, [null, 'open', 'closed'], true)
            && in_array($definition['inputs']['team'] ?? null, [null, 'Operations', 'Compliance'], true)
            && self::shareableComponents($definition['components'])
        );
        $this->registerProposalDisclosures($this->app->make(CapabilityProposals::class));

        $fields = ['title' => 'Review', 'status' => 'Status', 'summary' => 'Summary', 'internal_note' => 'Internal note'];
        $fields['resolution'] = 'Resolution';

        $catalog->registerResource('reviews', new Resource(
            Review::class,
            $fields,
            ['title', 'status'],
            static function (Builder $records, Operator $operator): void {
                if (!$operator->supervisor) {
                    $records->where('operator_id', $operator->getKey());
                }
            },
            static fn (Review $record, Operator $operator): array => $operator->supervisor
                ? array_keys($fields)
                : ['title', 'status', 'summary', 'resolution'],
        ));

        $resolutions = ['Reviewed', 'Duplicate'];
        $catalog->registerAction('close-review', new Action(
            'reviews',
            'Close review',
            ['resolution' => ['required', 'string', Rule::in($resolutions)]],
            static fn (Operator $operator, Review $review): bool => $review->status === 'open',
            static function (Operator $operator, Review $review, array $arguments): string {
                $updated = Review::query()->whereKey($review->getKey())->where('status', 'open')
                    ->update(['status' => 'closed', 'resolution' => $arguments['resolution']]);
                abort_unless($updated === 1, 409, 'This review is already closed.');

                return 'Review closed as '.$arguments['resolution'].'.';
            },
            authorizeConfirmation: static fn (Operator $operator, Review $review): bool => $operator->supervisor
                || (string) $review->operator_id === (string) $operator->getKey(),
        ));

        $catalog->registerComponent('close-review', new Component(
            'review-queue::close-review',
            ['record' => ['accepts' => 'record', 'required' => true, 'description' => 'The review to close. Bind the selected record.']],
            action: 'close-review',
        ));
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'review-queue');

        $statuses = ['open' => 'Open', 'closed' => 'Closed'];
        $teams = ['Operations' => 'Operations', 'Compliance' => 'Compliance'];
        $catalog->registerQuery('review-queue', new Query(
            'reviews',
            'Review queue',
            [
                'status' => ['label' => 'Status', 'rules' => ['nullable', Rule::in(array_keys($statuses))], 'options' => $statuses],
                'team' => ['label' => 'Team', 'rules' => ['nullable', Rule::in(array_keys($teams))], 'options' => $teams],
            ],
            static function (Builder $records, array $inputs): void {
                if (isset($inputs['status'])) {
                    $records->where('status', $inputs['status']);
                }

                if (isset($inputs['team'])) {
                    $records->whereHas('operator', fn (Builder $operator) => $operator->where('team', $inputs['team']));
                }
            },
        ));
    }

    private static function shareableComponents(array $nodes): bool
    {
        foreach ($nodes as $node) {
            foreach ($node['props'] ?? [] as $name => $value) {
                if (is_array($value) && array_keys($value) === ['bind'] && is_string($value['bind'])) {
                    continue;
                }

                if ($name !== 'title' || !in_array($value, ['Review queue', 'Record detail'], true)) {
                    return false;
                }
            }

            if (!self::shareableComponents($node['children'] ?? [])) {
                return false;
            }
        }

        return true;
    }
}
