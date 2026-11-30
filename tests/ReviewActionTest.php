<?php

declare(strict_types=1);

namespace Tests;

use Datashaman\AgenticAdmin\Action;
use Datashaman\AgenticAdmin\Agent;
use Datashaman\AgenticAdmin\Catalog;
use Datashaman\AgenticAdmin\Query;
use Datashaman\AgenticAdmin\SavedViews;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Gate;
use Illuminate\Testing\TestResponse;
use ReviewQueue\Operator;
use ReviewQueue\Review;
use RuntimeException;

final class ReviewActionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Artisan::call('migrate', ['--force' => true]);
    }

    public function createApplication(): Application
    {
        $app = require __DIR__.'/../examples/review-queue/bootstrap/app.php';
        $app->make(Kernel::class)->bootstrap();

        return $app;
    }

    public function test_an_operator_confirms_the_action_from_a_component_and_sees_the_change(): void
    {
        $operator = $this->operator('operator@review.test');
        $review = $this->review($operator);
        $definition = $this->definition();
        $this->app->instance(Agent::class, new class($definition) implements Agent
        {
            public function __construct(private readonly array $definition) {}

            public function compose(string $task, array $catalog): array
            {
                return $this->definition;
            }
        });
        $this->actingAs($operator);

        $this->getJson('/agentic-admin/catalog')->assertOk()
            ->assertJsonPath('actions.close-review.resource', 'reviews')
            ->assertJsonPath('components.close-review.interactions.0', 'request-action')
            ->assertJsonPath('components.close-review.action', 'close-review');

        $turn = $this->post('/agentic-admin', ['task' => 'Show open reviews'])->assertOk()
            ->assertSee($review->title)->assertDontSee('Close review');
        $selection = $this->post('/agentic-admin', [
            'definition' => $this->formValue($turn, 'definition'),
            'selected_record' => (string) $review->getKey(),
        ])->assertOk()->assertSee('Close review')->assertSee('name="arguments[2.0][resolution]"', false);

        $pending = $this->post('/agentic-admin/actions', [
            'definition' => $this->formValue($selection, 'definition'),
            'action_target' => $this->formValue($selection, 'action_target'),
            'request_action' => $this->formValue($selection, 'request_action'),
            'arguments' => ['2.0' => ['resolution' => 'Duplicate']],
        ])->assertOk()->assertSeeInOrder(['Confirm Close review', 'reviews #'.$review->id, $review->title, 'Duplicate'])
            ->assertDontSee('Protected note');
        self::assertSame('open', $review->fresh()->status);
        self::assertNull($review->fresh()->resolution);

        $url = $this->confirmationUrl($pending);
        $this->post($url)->assertOk()->assertSee('Review closed as Duplicate.');
        $this->post($url)->assertConflict();
        $this->post('/agentic-admin', [
            'definition' => json_encode($this->definition('closed'), JSON_THROW_ON_ERROR),
            'selected_record' => (string) $review->getKey(),
        ])->assertOk()->assertSeeInOrder(['Record detail', $review->title, 'closed', 'Duplicate']);
        self::assertSame('Duplicate', $review->fresh()->resolution);
    }

    public function test_a_confirmation_rejects_changed_details_and_cannot_be_transferred_to_another_invocation(): void
    {
        $operator = $this->operator('operator@review.test');
        $review = $this->review($operator);
        $other = $this->review($operator, 'Other review');
        $this->actingAs($operator);
        $url = $this->confirmationUrl($this->post('/agentic-admin/actions', $this->actionForm($review))->assertOk());
        $otherUrl = $this->confirmationUrl($this->post('/agentic-admin/actions', $this->actionForm($other))->assertOk());

        foreach ([['action' => 'reopen-review'], ['target' => (string) $other->id], ['arguments' => ['resolution' => 'Duplicate']]] as $change) {
            $this->postJson($url, $change)->assertUnprocessable()->assertJsonValidationErrors('confirmation');
        }

        $swappedUrl = strtok($otherUrl, '?').'?'.parse_url($url, PHP_URL_QUERY);
        $this->post($swappedUrl)->assertForbidden();
        self::assertSame('open', $review->fresh()->status);
        self::assertSame('open', $other->fresh()->status);

        $this->post($url)->assertOk();
        self::assertSame('Reviewed', $review->fresh()->resolution);
        self::assertSame('open', $other->fresh()->status);
    }

    public function test_an_operator_can_save_the_view_after_a_confirmation_and_reuse_it_in_a_fresh_session(): void
    {
        $operator = $this->operator('operator@review.test');
        $operator->update(['supervisor' => true]);
        $review = $this->review($operator);
        $other = $this->review($this->operator('other@review.test'), 'Other operator review');
        $definition = $this->definition() + ['sort' => ['field' => 'title', 'direction' => 'desc']];
        $agent = new class($definition) implements Agent
        {
            public int $calls = 0;

            public function __construct(private readonly array $definition) {}

            public function compose(string $task, array $catalog): array
            {
                $this->calls++;

                return $this->definition;
            }
        };
        $this->app->instance(Agent::class, $agent);
        $task = 'Show open reviews';
        $turn = $this->actingAs($operator)->post('/agentic-admin', ['task' => $task])
            ->assertOk()->assertSee($other->title);
        $selected = $this->post('/agentic-admin', [
            'definition' => $this->formValue($turn, 'definition'),
            'view_task' => $this->formValue($turn, 'view_task'),
            'selected_record' => (string) $review->getKey(),
        ])->assertOk()->assertSee('Close review');
        $pending = $this->post('/agentic-admin/actions', array_replace($this->actionForm($review), [
            'definition' => $this->formValue($selected, 'definition'),
            'action_target' => $this->formValue($selected, 'action_target'),
            'request_action' => $this->formValue($selected, 'request_action'),
            'view_task' => $this->formValue($selected, 'view_task'),
        ]))->assertOk();
        $confirmation = $this->confirmationUrl($pending);
        $suggestion = basename(dirname(parse_url($confirmation, PHP_URL_PATH)));
        $this->post('/agentic-admin/saved-views', [
            'suggestion' => $suggestion,
            'decision' => 'save',
            'name' => 'My review queue',
        ])->assertNotFound();
        $completed = $this->post($confirmation)
            ->assertOk()->assertSee('Review closed as Reviewed.')->assertSee('Save this View');
        $this->post('/agentic-admin/saved-views', [
            'suggestion' => $this->formValue($completed, 'suggestion'),
            'name' => 'My review queue',
            'decision' => 'save',
        ])->assertOk()->assertSee('Saved View');

        $this->app['session.store']->invalidate();
        $operator->update(['supervisor' => false]);
        $this->review($operator, 'Alpha new review');
        $this->review($operator, 'Zulu new review');
        $this->actingAs($operator->fresh())->post('/agentic-admin', ['task' => $task])
            ->assertOk()->assertSee('My review queue')
            ->assertSeeInOrder(['Zulu new review', 'Alpha new review'])
            ->assertSee('Select a record to inspect it.')
            ->assertDontSee($review->title)
            ->assertDontSee($other->title)
            ->assertDontSee('Protected note');
        self::assertSame(1, $agent->calls);
    }

    public function test_declining_a_save_suggestion_discards_it(): void
    {
        $operator = $this->operator('operator@review.test');
        $review = $this->review($operator);
        $this->useView($this->definition());
        $task = 'Show open reviews';
        $offer = $this->saveOffer($operator, $review, $task);
        $suggestion = $this->formValue($offer, 'suggestion');

        $this->post('/agentic-admin/saved-views', [
            'suggestion' => $suggestion,
            'name' => ' ',
            'decision' => 'save',
        ])->assertRedirect('/agentic-admin')->assertSessionHasErrors('name');
        $this->get('/agentic-admin')->assertSee('Save this View');

        $this->post('/agentic-admin/saved-views', [
            'suggestion' => $suggestion,
            'decision' => 'decline',
        ])->assertOk()->assertSee('Save suggestion declined.');
        $this->post('/agentic-admin/saved-views', [
            'suggestion' => $suggestion,
            'name' => 'Discarded queue',
            'decision' => 'save',
        ])->assertNotFound();
        $this->assertDatabaseEmpty('agentic_admin_saved_views');
    }

    public function test_an_operator_can_save_a_filtered_view_and_open_it_from_their_private_list(): void
    {
        $operator = $this->operator('operator@review.test');
        $operator->update(['supervisor' => true]);
        $other = $this->operator('other@review.test');
        $alpha = $this->review($operator, 'Alpha closed review');
        $alpha->update(['status' => 'closed']);
        $this->review($other, 'Other operator’s closed review')->update(['status' => 'closed']);
        $this->review($operator, 'Still open review');
        $this->useView($this->definition());

        $list = '/agentic-admin/saved-views';
        $this->get($list)->assertRedirect('/login');
        $turn = $this->actingAs($operator)->post('/agentic-admin', ['task' => 'Show my review queue'])
            ->assertOk()->assertSee('My Saved Views');
        $refined = $this->post('/agentic-admin', [
            'definition' => $this->formValue($turn, 'definition'),
            'view_task' => $this->formValue($turn, 'view_task'),
            'apply_filters' => '1',
            'inputs' => ['status' => 'closed'],
            'sort' => ['field' => 'title', 'direction' => 'desc'],
        ])->assertOk()->assertSee('Save View');
        $selected = $this->post('/agentic-admin', [
            'definition' => $this->formValue($refined, 'definition'),
            'view_task' => $this->formValue($refined, 'view_task'),
            'selected_record' => (string) $alpha->getKey(),
        ])->assertOk()->assertSee('Protected note');
        $save = [
            'definition' => $this->formValue($selected, 'definition'),
            'view_task' => $this->formValue($selected, 'view_task'),
            'name' => 'Recent completed work',
        ];
        $created = $this->post($list.'/current', $save)->assertRedirect();
        $open = $created->headers->get('Location');

        $this->post($list.'/current', $save)->assertUnprocessable()
            ->assertSee('Choose a distinct View name for this task.')
            ->assertSee('Alpha closed review');
        $this->assertDatabaseCount('agentic_admin_saved_views', 1);
        $this->assertDatabaseEmpty('agentic_admin_invocations');

        $this->app['session.store']->invalidate();
        $operator->update(['supervisor' => false]);
        $this->review($operator, 'Zulu closed review')->update(['status' => 'closed']);
        $this->actingAs($operator->fresh())->get($list)->assertOk()
            ->assertSee('My Saved Views')->assertSee('Recent completed work')->assertSee($open);
        $this->get($open)->assertOk()->assertSee('Recent completed work')
            ->assertSeeInOrder(['Zulu closed review', 'Alpha closed review'])
            ->assertSee('Select a record to inspect it.')
            ->assertDontSee('Still open review')->assertDontSee('Other operator’s closed review')
            ->assertDontSee('Protected note');
        $this->post('/agentic-admin', ['task' => 'Show my review queue'])
            ->assertOk()->assertSee('Recent completed work');

        $this->actingAs($other)->get($list)->assertOk()->assertDontSee('Recent completed work');
        $this->get($open)->assertNotFound()->assertDontSee('Recent completed work');
        $this->postJson($list.'/current', $save)->assertUnprocessable()->assertJsonValidationErrors('view_task');
        $this->assertDatabaseCount('agentic_admin_saved_views', 1);
    }

    public function test_ambiguous_matches_ask_the_operator_and_remain_private(): void
    {
        $operator = $this->operator('operator@review.test');
        $first = $this->review($operator);
        $second = $this->review($operator, 'Supplier review');
        $this->useView($this->definition());
        $task = 'Show open reviews';

        $firstOffer = $this->saveOffer($operator, $first, $task);
        $secondOffer = $this->saveOffer($operator, $second, $task);
        $secondSuggestion = $this->formValue($secondOffer, 'suggestion');
        $other = $this->operator('other@review.test');
        $this->actingAs($other)
            ->post('/agentic-admin/saved-views', ['suggestion' => $secondSuggestion, 'decision' => 'decline'])
            ->assertNotFound();
        $this->actingAs($operator);
        $this->acceptOffer($firstOffer, 'Morning queue');
        $this->post('/agentic-admin/saved-views', [
            'suggestion' => $secondSuggestion,
            'name' => 'Morning queue',
            'decision' => 'save',
        ])->assertRedirect('/agentic-admin')->assertSessionHasErrors('name');
        $this->acceptOffer($secondOffer, 'Evening queue');
        $this->post('/agentic-admin/saved-views', ['suggestion' => $secondSuggestion, 'decision' => 'decline'])
            ->assertNotFound();
        $choices = $this->post('/agentic-admin', ['task' => "  SHOW   open reviews  "])
            ->assertOk()->assertSee('Choose a Saved View')->assertSee('Morning queue')->assertSee('Evening queue');
        $choice = $this->formValue($choices, 'saved_view');
        $this->post('/agentic-admin', ['task' => $task, 'saved_view' => $choice])
            ->assertOk()->assertSee('Evening queue')->assertDontSee('Choose a Saved View');
        $this->post('/agentic-admin', ['task' => 'Find supplier reviews'])
            ->assertOk()->assertDontSee('Evening queue')->assertDontSee('Morning queue');

        $this->actingAs($other);
        $this->post('/agentic-admin', ['task' => $task])->assertOk()->assertDontSee('Evening queue');
        $this->post('/agentic-admin', ['task' => $task, 'saved_view' => $choice])->assertNotFound();
    }

    public function test_an_operator_can_start_fresh_when_a_saved_query_or_component_is_removed(): void
    {
        $operator = $this->operator('operator@review.test');
        $task = 'Show open reviews';
        $this->useView($this->definition());
        $offer = $this->saveOffer($operator, $this->review($operator), $task);
        $id = $this->formValue($offer, 'suggestion');
        $this->acceptOffer($offer, 'Old queue');

        $original = $this->app->make(Catalog::class);
        $changed = new Catalog();
        $changed->registerResource('reviews', $original->resource('reviews'));
        $changed->registerQuery('fresh-queue', $original->query('review-queue'));
        $this->app->instance(Catalog::class, $changed);

        $this->post('/agentic-admin', ['task' => $task])->assertOk()
            ->assertSee('This Saved View cannot open')->assertSee('The requested Query is unavailable.')
            ->assertSee('Compose a fresh View');
        $this->get('/agentic-admin/saved-views/'.$id.'/open')->assertOk()
            ->assertSee('This Saved View cannot open')->assertSee('The requested Query is unavailable.')
            ->assertSee('Describe a task')->assertDontSee('name="definition"', false);

        $changed->registerQuery('review-queue', $original->query('review-queue'));
        $this->post('/agentic-admin', ['task' => $task])->assertOk()
            ->assertSee('This Saved View cannot open')->assertSee('A requested Component is unavailable.')
            ->assertSee('Compose a fresh View');

        $fresh = $this->definition();
        $fresh['query'] = 'fresh-queue';
        array_pop($fresh['components']);
        $this->useView($fresh);
        $this->review($operator, 'Available review');
        $this->post('/agentic-admin', ['task' => $task, 'fresh_view' => '1'])
            ->assertOk()->assertSee('Available review')->assertDontSee('This Saved View cannot open');
    }

    public function test_a_shared_view_uses_the_recipients_current_record_and_field_permissions(): void
    {
        $owner = $this->operator('owner@review.test');
        $owner->update(['supervisor' => true]);
        $recipient = $this->operator('recipient@review.test');
        $review = $this->review($owner);
        $this->review($owner, 'Owner-only review');
        $recipientReview = $this->review($recipient, 'Recipient review');
        $this->useView($this->definition());
        $this->app->make(SavedViews::class)->identifyOperatorsUsing(
            static fn (Operator $operator): string => $operator->team.':'.$operator->getKey(),
        );

        $offer = $this->saveOffer($owner, $review, 'Show open reviews');
        $id = $this->formValue($offer, 'suggestion');
        $this->acceptOffer($offer, 'Review queue');
        $share = '/agentic-admin/saved-views/'.$id.'/share';
        $this->actingAs($recipient)->get('/agentic-admin/saved-views/'.$id)->assertForbidden();
        $this->actingAs($recipient)->post($share)->assertNotFound();
        $this->actingAs($owner)->post('/agentic-admin', ['task' => 'Show open reviews'])
            ->assertOk()->assertSee('Share View');
        $link = $this->formValue($this->post($share)->assertOk(), 'shared_url');
        $owner->update(['team' => 'Compliance']);
        $this->actingAs($owner->fresh())->post($share)->assertNotFound();

        $opened = $this->actingAs($recipient)->get($link)->assertOk()
            ->assertSee('Review queue')->assertSee($recipientReview->title)
            ->assertSee('Select a record to inspect it.')
            ->assertDontSee('Owner-only review')->assertDontSee('Protected note')
            ->assertDontSee('Share View');
        $this->post('/agentic-admin', [
            'definition' => $this->formValue($opened, 'definition'),
            'selected_record' => (string) $recipientReview->getKey(),
        ])->assertOk()->assertSee('Check the invoice total')->assertDontSee('Protected note');

        $recipient->update(['team' => 'Compliance']);
        $this->actingAs($recipient->fresh())->get($link)->assertNotFound()
            ->assertDontSee('Review queue')->assertDontSee($recipientReview->title);

        $recipient->update(['team' => 'Operations']);
        $this->app->instance(Catalog::class, new Catalog());
        $this->actingAs($recipient->fresh())->get($link)->assertOk()
            ->assertSee('This Saved View cannot open')->assertSee('Describe a task')
            ->assertDontSee('name="definition"', false);
        $owner->update(['team' => 'Operations']);
        $this->actingAs($owner->fresh())->post($share)->assertUnprocessable()->assertDontSee('Share link');
    }

    public function test_sharing_checks_saved_literals_and_filters_even_when_no_rows_match(): void
    {
        $owner = $this->operator('owner@review.test');
        $owner->update(['supervisor' => true]);
        $recipient = $this->operator('recipient@review.test');
        $literal = 'Confidential case title';
        $filter = 'Restricted incident reference';
        $query = $this->app->make(Catalog::class)->query('review-queue');
        $this->app->make(Catalog::class)->registerQuery('reference-queue', new Query(
            $query->resource,
            $query->label,
            $query->filters + ['reference' => ['label' => 'Reference', 'rules' => ['string']]],
            static function (Builder $records, array $inputs) use ($query): void {
                ($query->apply)($records, $inputs);
                $records->where('internal_note', $inputs['reference']);
            },
        ));
        Gate::before(static fn (Operator $operator): bool => true);

        $literalDefinition = $this->definition();
        $detail = $literalDefinition['components'][1];
        $detail['props']['title'] = $literal;
        $literalDefinition['components'][2]['children'][] = $detail;
        $fieldListDefinition = $this->definition();
        $fieldListDefinition['components'][1]['props']['fields'] = ['internal_note'];
        $filterDefinition = $this->definition();
        $filterDefinition['query'] = 'reference-queue';
        $filterDefinition['inputs']['reference'] = $filter;
        $restrictedViews = [];
        foreach ([[$literalDefinition, $literal], [$fieldListDefinition, 'internal_note'], [$filterDefinition, $filter]] as [$definition, $restricted]) {
            $this->useView($definition);
            $task = $definition['query'].' for '.$restricted;
            $review = $this->review($owner);
            $review->update(['internal_note' => $filter]);
            $offer = $this->saveOffer($owner, $review, $task);
            $share = '/agentic-admin/saved-views/'.$this->formValue($offer, 'suggestion').'/share';
            $this->acceptOffer($offer, 'Review queue');
            $this->post('/agentic-admin', ['task' => $task])->assertOk()->assertSee('No records match these filters.');
            $this->post($share)->assertForbidden()->assertDontSee($restricted);
            $restrictedViews[$share] = $restricted;
        }

        $this->app->make(SavedViews::class)->authorizeDisclosureUsing(
            static fn (Operator $operator, array $view, array $definition): bool => $operator->supervisor
                || (!isset($definition['inputs']['reference'])
                    && !isset($definition['components'][2]['children'][1]['props']['title'])
                    && !isset($definition['components'][1]['props']['fields'])),
        );
        foreach ($restrictedViews as $share => $restricted) {
            $link = $this->formValue($this->actingAs($owner)->post($share)->assertOk(), 'shared_url');
            $this->actingAs($recipient)->get($link)->assertNotFound()
                ->assertDontSee($restricted)->assertDontSee('name="definition"', false);
        }
    }

    public function test_an_action_request_requires_a_supported_component_visible_target_and_valid_arguments(): void
    {
        $operator = $this->operator('operator@review.test');
        $review = $this->review($operator);
        $other = $this->review($this->operator('another@review.test'));
        $this->actingAs($operator);
        $form = $this->actionForm($review);

        $this->postJson('/agentic-admin/actions', array_replace($form, ['request_action' => '1', 'action' => 'close-review']))
            ->assertUnprocessable()->assertJsonValidationErrors('request_action');
        $this->postJson('/agentic-admin/actions', array_replace($form, ['action_target' => (string) $other->id]))
            ->assertNotFound();
        $this->postJson('/agentic-admin/actions', array_replace($form, ['arguments' => ['2.0' => ['resolution' => 'Other']]]))
            ->assertUnprocessable()->assertJsonValidationErrors('resolution');
        self::assertSame('open', $review->fresh()->status);
        self::assertSame('open', $other->fresh()->status);
        $this->assertDatabaseEmpty('agentic_admin_invocations');
    }

    public function test_confirmation_rechecks_the_operator_and_current_record_visibility(): void
    {
        $supervisor = $this->operator('supervisor@review.test');
        $supervisor->update(['supervisor' => true]);
        $owner = $this->operator('owner@review.test');
        $review = $this->review($owner);
        $this->actingAs($supervisor);
        $url = $this->confirmationUrl($this->post('/agentic-admin/actions', $this->actionForm($review))->assertOk());

        $this->actingAs($owner)->post($url)->assertNotFound();
        $supervisor->update(['supervisor' => false]);
        $this->actingAs($supervisor->fresh())->post($url)->assertNotFound();
        self::assertSame('open', $review->fresh()->status);
    }

    public function test_confirmation_rechecks_action_and_confirmation_policy(): void
    {
        $operator = $this->operator('operator@review.test');
        $review = $this->review($operator);
        $this->actingAs($operator);
        $catalog = $this->app->make(Catalog::class);
        $action = $catalog->action('close-review');
        $catalog->registerAction('close-review', new Action(
            $action->resource, $action->label, $action->rules, $action->authorize, $action->handle,
            authorizeConfirmation: static fn (Operator $operator): bool => $operator->team === 'Operations',
        ));
        $url = $this->confirmationUrl($this->post('/agentic-admin/actions', $this->actionForm($review))->assertOk());

        $review->update(['status' => 'closed']);
        $this->post($url)->assertForbidden();
        $review->update(['status' => 'open']);
        $operator->update(['team' => 'Compliance']);
        $this->actingAs($operator->fresh())->post($url)->assertForbidden();
        self::assertSame('open', $review->fresh()->status);
        self::assertNull($review->fresh()->resolution);
    }

    public function test_overlapping_confirmations_invoke_the_handler_only_once(): void
    {
        $operator = $this->operator('operator@review.test');
        $review = $this->review($operator);
        $this->actingAs($operator);
        $catalog = $this->app->make(Catalog::class);
        $action = $catalog->action('close-review');
        $handlerCalls = 0;
        $overlap = null;
        $confirmDuringAuthorization = null;
        $catalog->registerAction('close-review', new Action(
            $action->resource, $action->label, $action->rules, $action->authorize,
            static function (Operator $operator, Review $review, array $arguments) use ($action, &$handlerCalls): string {
                $handlerCalls++;

                return ($action->handle)($operator, $review, $arguments);
            },
            authorizeConfirmation: function () use (&$confirmDuringAuthorization, &$overlap): bool {
                // Both requests read the pending invocation before either can claim it.
                if ($confirmDuringAuthorization !== null) {
                    $url = $confirmDuringAuthorization;
                    $confirmDuringAuthorization = null;
                    $overlap = $this->post($url);
                }

                return true;
            },
        ));
        $url = $this->confirmationUrl($this->post('/agentic-admin/actions', $this->actionForm($review))->assertOk());
        $confirmDuringAuthorization = $url;
        $this->post($url)->assertConflict();

        $overlap->assertOk()->assertSee('Review closed as Reviewed.');
        $this->post($url)->assertConflict();
        self::assertSame(1, $handlerCalls);
        self::assertSame('closed', $review->fresh()->status);
        self::assertSame('Reviewed', $review->fresh()->resolution);
    }

    public function test_a_handler_failure_after_an_effect_leaves_the_confirmation_consumed(): void
    {
        $operator = $this->operator('operator@review.test');
        $review = $this->review($operator);
        $this->actingAs($operator);
        $catalog = $this->app->make(Catalog::class);
        $action = $catalog->action('close-review');
        $catalog->registerAction('close-review', new Action(
            $action->resource, $action->label, $action->rules, $action->authorize,
            static function (Operator $operator, Review $review, array $arguments) use ($action): never {
                ($action->handle)($operator, $review, $arguments);

                throw new RuntimeException('The handler failed after updating the review.');
            },
        ));

        $url = $this->confirmationUrl($this->post('/agentic-admin/actions', $this->actionForm($review))->assertOk());
        $this->post($url)->assertServerError();
        $this->post($url)->assertConflict();
        self::assertSame('Reviewed', $review->fresh()->resolution);
    }

    public function test_a_host_can_allow_an_action_without_confirmation(): void
    {
        $operator = $this->operator('operator@review.test');
        $review = $this->review($operator);
        $catalog = $this->app->make(Catalog::class);
        $action = $catalog->action('close-review');
        $catalog->registerAction('close-review', new Action(
            $action->resource, $action->label, $action->rules, $action->authorize, $action->handle,
            requiresConfirmation: static fn (Operator $operator): bool => $operator->team !== 'Operations',
        ));

        $this->actingAs($operator)->post('/agentic-admin/actions', $this->actionForm($review))
            ->assertOk()->assertSee('Review closed as Reviewed.')->assertDontSee('Confirm Close review');
        $this->assertDatabaseEmpty('agentic_admin_invocations');
        self::assertSame('closed', $review->fresh()->status);
    }

    private function definition(string $status = 'open'): array
    {
        $record = ['record' => ['bind' => 'context.selectedRecord']];

        return [
            'query' => 'review-queue',
            'inputs' => ['status' => $status],
            'components' => [
                ['type' => 'table', 'props' => ['rows' => ['bind' => 'query.records']]],
                ['type' => 'detail', 'props' => $record],
                ['type' => 'stack', 'children' => [['type' => 'close-review', 'props' => $record]]],
            ],
        ];
    }

    private function useView(array $definition): void
    {
        $this->app->instance(Agent::class, new class($definition) implements Agent
        {
            public function __construct(private readonly array $definition) {}

            public function compose(string $task, array $catalog): array
            {
                return $this->definition;
            }
        });
    }

    private function saveOffer(Operator $operator, Review $review, string $task): TestResponse
    {
        $turn = $this->actingAs($operator)->post('/agentic-admin', ['task' => $task])
            ->assertOk();
        $pending = $this->post('/agentic-admin/actions', array_replace($this->actionForm($review), [
            'definition' => $this->formValue($turn, 'definition'),
            'view_task' => $this->formValue($turn, 'view_task'),
        ]))->assertOk();

        return $this->post($this->confirmationUrl($pending))->assertOk()->assertSee('Save this View');
    }

    private function acceptOffer(TestResponse $offer, string $name): void
    {
        $this->post('/agentic-admin/saved-views', [
            'suggestion' => $this->formValue($offer, 'suggestion'),
            'name' => $name,
            'decision' => 'save',
        ])->assertOk()->assertSee('Saved View created.');
    }

    private function actionForm(Review $review): array
    {
        return [
            'definition' => json_encode($this->definition(), JSON_THROW_ON_ERROR),
            'action_target' => (string) $review->getKey(),
            'request_action' => '2.0',
            'arguments' => ['2.0' => ['resolution' => 'Reviewed']],
        ];
    }

    private function formValue(TestResponse $response, string $field): string
    {
        self::assertSame(1, preg_match('/name="'.preg_quote($field, '/').'" value="([^"]+)"/', $response->getContent(), $matches));

        return html_entity_decode($matches[1], ENT_QUOTES, 'UTF-8');
    }

    private function confirmationUrl(TestResponse $response): string
    {
        self::assertSame(1, preg_match('/action="([^"]+\/confirm\?[^"]+)"/', $response->getContent(), $matches));

        return html_entity_decode($matches[1], ENT_QUOTES, 'UTF-8');
    }

    private function operator(string $email): Operator
    {
        return Operator::create(['name' => $email, 'email' => $email, 'team' => 'Operations', 'password' => 'unused']);
    }

    private function review(Operator $operator, string $title = 'Invoice discrepancy'): Review
    {
        return Review::create([
            'operator_id' => $operator->getKey(),
            'title' => $title,
            'status' => 'open',
            'summary' => 'Check the invoice total',
            'internal_note' => 'Protected note',
        ]);
    }
}
