<?php

declare(strict_types=1);

namespace Tests;

use Datashaman\AgenticAdmin\Action;
use Datashaman\AgenticAdmin\Agent;
use Datashaman\AgenticAdmin\Catalog;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Artisan;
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
