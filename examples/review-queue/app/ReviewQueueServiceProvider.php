<?php

declare(strict_types=1);

namespace ReviewQueue;

use Datashaman\AgenticAdmin\Action;
use Datashaman\AgenticAdmin\Agent;
use Datashaman\AgenticAdmin\Catalog;
use Datashaman\AgenticAdmin\Component;
use Datashaman\AgenticAdmin\Query;
use Datashaman\AgenticAdmin\Resource;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rule;

final class ReviewQueueServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(Agent::class, ReviewQueueAgent::class);
    }

    public function boot(Catalog $catalog): void
    {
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
            ['record' => ['type' => 'record', 'required' => true, 'binding' => 'context.selectedRecord']],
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
}
