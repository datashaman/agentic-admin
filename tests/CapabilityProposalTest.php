<?php

declare(strict_types=1);

namespace Tests;

use Datashaman\AgenticAdmin\Catalog;
use Datashaman\AgenticAdmin\CapabilityProposals;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Laravel\Ai\StructuredAnonymousAgent;
use ReviewQueue\DemoSeeder;
use ReviewQueue\Operator;
use ReviewQueue\Review;

final class CapabilityProposalTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Artisan::call('migrate', ['--force' => true]);
        (new DemoSeeder())->run();
    }

    public function createApplication(): Application
    {
        $app = require __DIR__.'/../examples/review-queue/bootstrap/app.php';

        $app->make(Kernel::class)->bootstrap();

        return $app;
    }

    public function test_a_developer_can_review_a_proposal_without_access_to_the_underlying_review(): void
    {
        $operator = $this->operator('supervisor@review.test');
        $reviewer = $this->operator('developer@review.test');
        $record = Review::where('operator_id', $operator->getKey())->sole();
        $task = "Count reviews by status for {$record->title}. My note says {$record->internal_note}";
        $this->fakeOutcomes([
            'missing_capability' => 'query:review-count-by-status',
            'task_summary' => $task,
            'capability' => $record->title,
            'enables' => $record->internal_note,
            'extra' => ['record' => $record->getAttributes()],
        ]);

        $this->actingAs($operator);
        $catalog = $this->getJson('/agentic-admin/catalog')->assertOk()->json();
        $this->post('/agentic-admin', ['task' => $task, 'missing_capability' => 'component:review-timeline'])->assertOk()
            ->assertSee('Capability Proposal recorded')
            ->assertDontSee(route('agentic-admin.capability-proposals'))
            ->assertDontSee($task)
            ->assertDontSee($record->internal_note);
        $this->getJson('/agentic-admin/catalog')->assertExactJson($catalog)
            ->assertJsonMissingPath('queries.review-count-by-status');
        $this->get('/agentic-admin/capability-proposals')->assertForbidden();

        $persisted = DB::table('capability_proposals')->sole();
        self::assertSame('review-count-by-status', $persisted->capability);
        foreach ([$task, $record->title, $record->internal_note] as $protected) {
            self::assertStringNotContainsString($protected, json_encode($persisted, JSON_THROW_ON_ERROR));
        }

        $this->app['session.store']->invalidate();
        $this->actingAsGuest()->getJson('/agentic-admin/capability-proposals')->assertUnauthorized();
        $this->actingAs($reviewer);
        $this->post('/agentic-admin', [
            'definition' => json_encode([
                'query' => 'review-queue',
                'inputs' => [],
                'components' => [
                    ['type' => 'table', 'props' => ['rows' => ['bind' => 'query.records']]],
                    ['type' => 'detail', 'props' => ['record' => ['bind' => 'context.selectedRecord']]],
                ],
            ], JSON_THROW_ON_ERROR),
            'selected_record' => (string) $record->getKey(),
        ])->assertNotFound()->assertDontSee($record->title)->assertDontSee($record->internal_note);

        $this->get('/agentic-admin')->assertSee('Capability Proposals');
        $this->get('/agentic-admin/capability-proposals')->assertOk()
            ->assertSee('The Operator wants an overview of review workload by status.')
            ->assertSee('review-count-by-status')
            ->assertSee('Count reviews by status within the Operator')
            ->assertDontSee('Describe a task')
            ->assertDontSee($task)
            ->assertDontSee($record->title)
            ->assertDontSee($record->internal_note);
    }

    public function test_only_agent_outcomes_for_disclosed_and_unavailable_capabilities_create_proposals(): void
    {
        $this->actingAs($this->operator('operator@review.test'));

        $catalog = $this->app->make(Catalog::class);
        $catalog->registerQuery('review-count-by-status', $catalog->query('review-queue'));
        $this->fakeOutcomes(
            ['missing_capability' => 'query:review-count-by-status'],
            ['missing_capability' => 'query:private-record-value'],
            ['missing_capability' => ['name' => 'action:assign-review']],
            ['missing_capability' => 'action:assign-review'],
            ['missing_capability' => 'component:review-timeline'],
        );

        $this->postJson('/agentic-admin', [
            'definition' => '{"missing_capability":"action:assign-review"}',
        ])->assertUnprocessable()->assertJsonValidationErrors('definition');
        for ($attempt = 0; $attempt < 3; $attempt++) {
            $this->post('/agentic-admin', ['task' => 'Find a missing capability'])->assertUnprocessable()
                ->assertSee('This admin can’t complete the requested task with its current capabilities.')
                ->assertDontSee('private-record-value');
        }
        $this->assertDatabaseEmpty('capability_proposals');

        $this->post('/agentic-admin', ['task' => 'Assign this review'])->assertOk();
        $this->post('/agentic-admin', ['task' => 'Show the review history'])->assertOk();
        $this->assertDatabaseCount('capability_proposals', 2);
        $this->assertDatabaseHas('capability_proposals', ['kind' => 'action', 'capability' => 'assign-review']);
        $this->assertDatabaseHas('capability_proposals', ['kind' => 'component', 'capability' => 'review-timeline']);
        $this->getJson('/agentic-admin/catalog')->assertOk()
            ->assertJsonMissingPath('actions.assign-review')
            ->assertJsonMissingPath('components.review-timeline');
    }

    public function test_an_unsupported_task_explains_the_limitation_and_points_to_a_registered_query(): void
    {
        $this->fakeOutcomes([
            'unsupported_task' => 'CSV export is unavailable in this admin.',
            'alternative_query' => 'review-queue',
        ]);

        $this->actingAs($this->operator('operator@review.test'))
            ->post('/agentic-admin', ['task' => 'Export my review queue to CSV'])
            ->assertUnprocessable()
            ->assertSee('CSV export is unavailable in this admin.')
            ->assertSee('Try asking to see Review queue.')
            ->assertSee('Describe a task')
            ->assertDontSee('name="definition"', false);
        $this->assertDatabaseEmpty('capability_proposals');
    }

    public function test_a_developer_can_dismiss_grouped_proposals_and_new_requests_resurface_them(): void
    {
        $operator = $this->operator('operator@review.test');
        $developer = $this->operator('developer@review.test');
        $query = ['missing_capability' => 'query:review-count-by-status'];
        $this->fakeOutcomes($query, ['missing_capability' => 'action:assign-review'], $query, $query, $query);
        $queue = '/agentic-admin/capability-proposals';
        $task = ['task' => 'Count reviews by status'];

        $this->actingAs($operator)->post('/agentic-admin', $task)->assertOk();
        $this->post('/agentic-admin', ['task' => 'Assign this review'])->assertOk();
        $this->travel(5)->minutes();
        $this->post('/agentic-admin', $task)->assertOk();
        $latest = now()->toDateTimeString();

        $grouped = $this->actingAs($developer)->get($queue)->assertOk()
            ->assertSeeInOrder(['review-count-by-status', '<td>2</td>', $latest, 'assign-review'], false);
        self::assertSame(1, substr_count($grouped->getContent(), '<code>review-count-by-status</code>'));
        $dismiss = $this->dismissUrl($grouped);
        $this->actingAs($operator)->post($dismiss)->assertForbidden();

        $this->post('/agentic-admin', $task)->assertOk();
        $this->actingAs($developer)->post($dismiss)->assertRedirect($queue);
        $current = $this->get($queue)->assertOk()
            ->assertSeeInOrder(['review-count-by-status', '<td>3</td>'], false);
        $this->post($this->dismissUrl($current))->assertRedirect($queue);
        $this->get($queue)->assertOk()->assertDontSee('review-count-by-status')->assertSee('assign-review');

        $this->actingAs($operator)->post('/agentic-admin', $task)->assertOk();
        $this->actingAs($developer)->get($queue)->assertOk()
            ->assertSeeInOrder(['review-count-by-status', '<td>4</td>'], false);
        $this->assertDatabaseCount('capability_proposals', 5);
    }

    public function test_the_developer_queue_marks_a_proposal_shipped_when_its_capability_is_registered(): void
    {
        $this->app->make(CapabilityProposals::class)->register(
            'component',
            'review-count-by-status',
            'The Operator wants a workload summary component.',
            'Show totals from an authorized Query.',
        );
        $this->fakeOutcomes(
            ['missing_capability' => 'query:review-count-by-status'],
            ['missing_capability' => 'component:review-count-by-status'],
        );
        $this->actingAs($this->operator('operator@review.test'))
            ->post('/agentic-admin', ['task' => 'Count reviews by status'])->assertOk();
        $this->post('/agentic-admin', ['task' => 'Show totals in a summary component'])->assertOk();
        $queue = '/agentic-admin/capability-proposals';
        $this->actingAs($this->operator('developer@review.test'))->get($queue)->assertOk()
            ->assertSee('review-count-by-status')->assertDontSee('Shipped');

        $catalog = $this->app->make(Catalog::class);
        $catalog->registerQuery('review-count-by-status', $catalog->query('review-queue'));
        $this->get($queue)->assertOk()->assertSeeInOrder([
            'Component <code>review-count-by-status</code>', '<td>Open</td>',
            'Query <code>review-count-by-status</code>', '<td>Shipped</td>',
        ], false);
    }

    public function test_unregistered_alternatives_are_hidden_and_unsupported_messages_are_plain_text(): void
    {
        $this->fakeOutcomes([
            'unsupported_task' => '<strong>CSV export is unavailable.</strong>',
            'alternative_query' => 'invented-export-query',
        ], [
            'unsupported_task' => ['message' => 'Invalid shape'],
            'alternative_query' => ['review-queue'],
        ]);

        $this->actingAs($this->operator('operator@review.test'));
        $this->post('/agentic-admin', ['task' => 'Export my review queue to CSV'])
            ->assertUnprocessable()
            ->assertSee('<strong>CSV export is unavailable.</strong>')
            ->assertDontSee('<strong>CSV export is unavailable.</strong>', false)
            ->assertDontSee('invented-export-query')
            ->assertDontSee('Try asking to see');
        $this->post('/agentic-admin', ['task' => 'Export my review queue to CSV'])
            ->assertUnprocessable()
            ->assertSee('This admin can’t complete the requested task with its current capabilities.')
            ->assertDontSee('Invalid shape')
            ->assertDontSee('Try asking to see');
        $this->assertDatabaseEmpty('capability_proposals');
    }

    private function operator(string $email): Operator
    {
        return Operator::where('email', $email)->sole();
    }

    private function dismissUrl(TestResponse $queue): string
    {
        self::assertSame(1, preg_match('~action="([^"]+/dismiss)"~', $queue->getContent(), $matches));

        return html_entity_decode($matches[1], ENT_QUOTES, 'UTF-8');
    }

    private function fakeOutcomes(array ...$outcomes): void
    {
        config(['ai.providers.openai.key' => 'example-test-key']);
        StructuredAnonymousAgent::fake(array_map(
            static fn (array $outcome): array => ['definition' => json_encode($outcome, JSON_THROW_ON_ERROR)],
            $outcomes,
        ));
    }
}
