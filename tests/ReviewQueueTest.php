<?php

declare(strict_types=1);

namespace Tests;

use Datashaman\AgenticAdmin\Agent;
use Datashaman\AgenticAdmin\Catalog;
use Datashaman\AgenticAdmin\Component;
use Illuminate\Auth\GenericUser;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Artisan;
use Laravel\Ai\Prompts\AgentPrompt;
use Laravel\Ai\StructuredAnonymousAgent;
use ReviewQueue\DemoSeeder;
use ReviewQueue\Operator;
use ReviewQueue\Review;

final class ReviewQueueTest extends TestCase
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

    public function test_an_operator_can_open_the_admin(): void
    {
        $this->actingAs(new GenericUser(['id' => 1]))
            ->get('/agentic-admin')
            ->assertOk()
            ->assertSee('Describe a task');
    }

    public function test_an_operator_can_ask_for_a_view_of_their_review_queue(): void
    {
        $operator = $this->operator('operator@review.test');
        $other = $this->operator('other@review.test');
        $this->review($operator, 'Open vendor check');
        $this->review($operator, 'Completed vendor check', 'closed');
        $this->review($other, 'Another reviewer’s work');

        $this->useAgent($this->definition());

        $this->actingAs($operator)->post('/agentic-admin', ['task' => 'Show open reviews'])
            ->assertOk()
            ->assertSee('Open vendor check')
            ->assertDontSee('Completed vendor check')
            ->assertDontSee('Another reviewer’s work')
            ->assertDontSee('Protected review note');
    }

    public function test_the_example_operator_can_sign_in_and_use_the_configured_agent(): void
    {
        (new DemoSeeder())->run();
        config(['ai.providers.openai.key' => 'example-test-key']);
        StructuredAnonymousAgent::fake([['definition' => json_encode($this->definition(), JSON_THROW_ON_ERROR)]]);

        $this->post('/login', ['email' => 'operator@review.test', 'password' => 'review-queue-demo'])
            ->assertRedirect('/agentic-admin');

        $this->post('/agentic-admin', [
            'task' => 'Show my outstanding work',
            'application_brief' => 'Operator-supplied override',
        ])->assertOk()
            ->assertSee('Invoice discrepancy')
            ->assertDontSee('Contract renewal')
            ->assertDontSee('Supervisor-only review note');

        StructuredAnonymousAgent::assertPrompted(static function (AgentPrompt $prompt): bool {
            $instructions = (string) $prompt->agent->instructions();

            return $prompt->prompt === 'Show my outstanding work'
                && str_contains($instructions, '"application_brief":')
                && str_contains($instructions, 'outstanding work means open reviews')
                && !str_contains($instructions, 'Operator-supplied override')
                && !str_contains($instructions, 'Supervisor-only review note');
        });
    }

    public function test_the_component_catalog_exposes_inputs_slots_and_interactions(): void
    {
        $this->getJson('/agentic-admin/catalog')->assertUnauthorized();

        $this->actingAs($this->operator('operator@review.test'))->getJson('/agentic-admin/catalog')
            ->assertOk()
            ->assertJsonPath('components.table.inputs.rows.binding', 'query.records')
            ->assertJsonPath('components.table.interactions.0', 'select-record')
            ->assertJsonPath('components.stack.childSlots.0', 'children')
            ->assertJsonPath('queries.review-queue.filters.status.options.open', 'Open')
            ->assertJsonMissingPath('application_brief')
            ->assertJsonMissingPath('queries.review-queue.sort.internal_note');
    }

    public function test_an_operator_can_filter_sort_and_inspect_authorized_records(): void
    {
        $operator = $this->operator('operator@review.test');
        $other = $this->operator('other@review.test');
        $first = $this->review($operator, 'Alpha closed review', 'closed');
        $this->review($operator, 'Zulu closed review', 'closed');
        $open = $this->review($operator, 'Still open review');
        $hidden = $this->review($other, 'Other operator review', 'closed');
        $this->useAgent($this->definition());
        $this->actingAs($operator);

        $turn = $this->post('/agentic-admin', ['task' => 'Show open reviews'])->assertOk();
        self::assertSame(1, preg_match('/name="definition" value="([^"]+)"/', $turn->getContent(), $matches));
        $definition = html_entity_decode($matches[1], ENT_QUOTES, 'UTF-8');

        $form = [
            'definition' => $definition,
            'inputs' => ['status' => 'closed', 'team' => 'Operations'],
            'sort' => ['field' => 'title', 'direction' => 'desc'],
        ];
        $this->post('/agentic-admin', $form + ['selected_record' => (string) $open->getKey()])
            ->assertOk()->assertSeeInOrder(['Record detail', 'Still open review', 'Public review summary']);

        $refined = $this->post('/agentic-admin', $form + ['apply_filters' => '1'])->assertOk()
            ->assertSeeInOrder(['Zulu closed review', 'Alpha closed review'])
            ->assertDontSee('Still open review')
            ->assertSee('Select a record to inspect it.');

        self::assertSame(1, preg_match('/name="definition" value="([^"]+)"/', $refined->getContent(), $matches));
        $selection = ['definition' => html_entity_decode($matches[1], ENT_QUOTES, 'UTF-8')];
        $this->post('/agentic-admin', $selection + ['selected_record' => (string) $first->getKey()])->assertOk()
            ->assertSeeInOrder(['Record detail', 'Alpha closed review', 'Public review summary'])
            ->assertDontSee('Protected review note');

        $this->postJson('/agentic-admin', $selection + ['selected_record' => (string) $hidden->getKey()])
            ->assertNotFound()
            ->assertSee('That record is no longer in these results.')
            ->assertDontSee('Other operator review');
    }

    public function test_a_query_can_filter_visible_records_through_a_relationship(): void
    {
        $supervisor = $this->operator('supervisor@review.test');
        $supervisor->update(['supervisor' => true]);
        $another = $this->operator('other@review.test');
        $another->update(['team' => 'Compliance']);
        $this->review($supervisor, 'Operations review');
        $this->review($another, 'Compliance review');
        $this->useAgent(array_replace($this->definition(), ['inputs' => ['team' => 'Compliance']]));

        $this->actingAs($supervisor)->post('/agentic-admin', ['task' => 'Show Compliance reviews'])
            ->assertOk()->assertSee('Compliance review')->assertDontSee('Operations review');
    }

    public function test_agent_views_reject_invalid_components_bindings_filters_and_sorts(): void
    {
        $this->actingAs($this->operator('operator@review.test'));
        $invalid = [
            [['components' => [['type' => 'arbitrary-template']]], 'definition.components'],
            [['components' => [['type' => 'table', 'props' => ['rows' => ['bind' => 'context.selectedRecord']]]]], 'definition.components'],
            [['components' => [['type' => 'detail', 'props' => ['record' => ['bind' => 'context.selectedRecord']], 'children' => []]]], 'definition.components'],
            [['inputs' => ['status' => 'unregistered']], 'inputs.status'],
            [['inputs' => ['private' => 'value']], 'inputs'],
            [['sort' => ['field' => 'internal_note', 'direction' => 'desc']], 'sort.field'],
        ];

        foreach ($invalid as [$override, $error]) {
            $this->useAgent(array_replace($this->definition(), $override));
            $this->postJson('/agentic-admin', ['task' => 'Show reviews'])
                ->assertUnprocessable()
                ->assertJsonValidationErrors($error);
        }

        $this->postJson('/agentic-admin', [
            'definition' => json_encode($this->definition(), JSON_THROW_ON_ERROR),
            'sort' => ['field' => 'internal_note', 'direction' => 'asc'],
            'apply_filters' => '1',
        ])->assertUnprocessable()->assertJsonValidationErrors('sort.field');
    }

    public function test_a_host_component_can_bind_to_a_host_value_derived_from_authorized_data(): void
    {
        $operator = $this->operator('operator@review.test');
        $another = $this->operator('other@review.test');
        $this->review($operator, 'Visible review');
        $this->review($another, 'Invisible review');

        $catalog = $this->app->make(Catalog::class);
        $catalog->registerBinding('host.summaryTitle', fn (array $data): string => count($data['query.records']).' visible review');
        $catalog->registerComponent('host-summary', new Component('agentic-admin::components.detail', [
            'title' => ['type' => 'string', 'binding' => 'host.summaryTitle'],
            'record' => ['type' => 'record', 'required' => true, 'binding' => 'context.selectedRecord'],
        ]));
        $this->useAgent(array_replace($this->definition(), [
            'components' => [
                ['type' => 'stack', 'children' => [
                    ['type' => 'host-summary', 'props' => [
                        'title' => ['bind' => 'host.summaryTitle'],
                        'record' => ['bind' => 'context.selectedRecord'],
                    ]],
                ]],
            ],
        ]));

        $this->actingAs($operator)->post('/agentic-admin', ['task' => 'Summarize my reviews'])
            ->assertOk()
            ->assertSee('1 visible review')
            ->assertDontSee('Invisible review');
    }

    private function definition(): array
    {
        return [
            'query' => 'review-queue',
            'inputs' => ['status' => 'open'],
            'sort' => ['field' => 'title', 'direction' => 'asc'],
            'components' => [
                ['type' => 'table', 'props' => ['title' => 'Review queue', 'rows' => ['bind' => 'query.records']]],
                ['type' => 'detail', 'props' => ['record' => ['bind' => 'context.selectedRecord']]],
            ],
        ];
    }

    private function useAgent(array $definition): void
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

    private function operator(string $email): Operator
    {
        return Operator::create([
            'name' => $email,
            'email' => $email,
            'team' => 'Operations',
            'password' => 'not-used-in-tests',
        ]);
    }

    private function review(Operator $operator, string $title, string $status = 'open'): Review
    {
        return Review::create([
            'operator_id' => $operator->getKey(),
            'title' => $title,
            'status' => $status,
            'summary' => 'Public review summary',
            'internal_note' => 'Protected review note',
        ]);
    }
}
