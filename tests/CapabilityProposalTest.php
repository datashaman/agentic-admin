<?php

declare(strict_types=1);

namespace Tests;

use Datashaman\AgenticAdmin\Catalog;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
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
                'components' => [['type' => 'detail', 'props' => ['record' => ['bind' => 'context.selectedRecord']]]],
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

    private function operator(string $email): Operator
    {
        return Operator::where('email', $email)->sole();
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
