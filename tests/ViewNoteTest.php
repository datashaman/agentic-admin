<?php

declare(strict_types=1);

namespace Tests;

use Datashaman\AgenticAdmin\SavedViews;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Laravel\Ai\Prompts\AgentPrompt;
use Laravel\Ai\StructuredAnonymousAgent;
use ReviewQueue\DemoSeeder;
use ReviewQueue\Operator;
use ReviewQueue\Review;

final class ViewNoteTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Artisan::call('migrate', ['--force' => true]);
        (new DemoSeeder())->run();
        config(['ai.providers.openai.key' => 'example-test-key']);
    }

    public function createApplication(): Application
    {
        $app = require __DIR__.'/../examples/review-queue/bootstrap/app.php';

        $app->make(Kernel::class)->bootstrap();

        return $app;
    }

    public function test_an_operator_can_note_the_current_view_and_only_the_notes_gate_can_read_it(): void
    {
        $operator = $this->operator('operator@review.test');
        $record = Review::where('operator_id', $operator->getKey())->where('status', 'closed')->sole();
        $savedViews = $this->app->make(SavedViews::class);
        $savedViews->identifyOperatorsUsing(static fn (Operator $user): string => $user->team.':'.$user->getKey());
        $definition = $this->definition();
        $task = 'Show open reviews and their details';
        $note = 'This layout repeats the heading. <script>example()</script>';
        $result = ['definition' => json_encode($definition, JSON_THROW_ON_ERROR)];
        StructuredAnonymousAgent::fake([$result, $result]);

        $this->actingAs($operator);
        $this->get('/agentic-admin')->assertDontSee('Leave a note about this result')->assertDontSee('View Notes');
        $catalog = $this->getJson('/agentic-admin/catalog')->assertOk()->json();
        $view = $this->post('/agentic-admin', ['task' => $task])->assertOk();
        $form = [
            'definition' => $this->hidden($view, 'definition'),
            'view_note_context' => $this->hidden($view, 'view_note_context'),
        ];
        $filtered = $this->post('/agentic-admin', $form + [
            'inputs' => ['status' => 'closed'],
            'sort' => ['field' => 'title', 'direction' => 'desc'],
            'apply_filters' => '1',
        ])->assertOk()->assertSee($record->title);
        $selected = $this->post('/agentic-admin', [
            'definition' => $this->hidden($filtered, 'definition'),
            'view_note_context' => $this->hidden($filtered, 'view_note_context'),
            'selected_record' => (string) $record->getKey(),
        ])->assertOk();

        $this->post('/agentic-admin/view-notes', [
            'view_note_context' => $this->hidden($selected, 'view_note_context'),
            'note' => $note,
            'task' => 'Client-supplied replacement',
            'definition' => 'Client-supplied replacement',
        ], ['Accept' => 'application/json'])->assertCreated()->assertExactJson(['message' => 'View Note saved.']);
        $this->get('/agentic-admin')->assertDontSee('View Note saved.')->assertDontSee($note);
        $this->getJson('/agentic-admin/catalog')->assertExactJson($catalog);

        $row = DB::table('agentic_admin_view_notes')->sole();
        self::assertSame(hash('sha256', $operator->team.':'.$operator->getKey()), $row->operator);
        self::assertNotNull($row->created_at);
        self::assertNotNull($row->payload);
        self::assertStringNotContainsString($note, $row->payload);
        self::assertStringNotContainsString($task, $row->payload);
        $payload = $this->payload($row->payload);
        self::assertSame($task, $payload['task']);
        self::assertSame($note, $payload['note']);
        self::assertSame(array_replace($definition, [
            'inputs' => ['status' => 'closed'],
            'sort' => ['field' => 'title', 'direction' => 'desc'],
        ]), $payload['definition']);
        self::assertSame((string) $record->getKey(), $payload['selected_record']);
        self::assertSame(1, $payload['page']);
        self::assertStringNotContainsString($record->title, json_encode($payload, JSON_THROW_ON_ERROR));

        $this->get('/agentic-admin/view-notes')->assertForbidden();
        $this->actingAs($this->operator('developer@review.test'))->get('/agentic-admin/capability-proposals')
            ->assertOk()->assertDontSee($note);
        $this->get('/agentic-admin/view-notes')->assertForbidden();
        $this->actingAs($this->operator('supervisor@review.test'))->get('/agentic-admin')->assertSee('View Notes');
        $this->get('/agentic-admin/view-notes')->assertOk()
            ->assertSee($task)->assertSee($note)->assertDontSee('<script>example()</script>', false)
            ->assertSee('View definition')->assertSee('review-queue')->assertSee('closed');

        $this->actingAs($operator)->post('/agentic-admin', ['task' => 'Show another View', 'note' => $note])->assertOk();
        StructuredAnonymousAgent::assertPrompted('Show another View');
        StructuredAnonymousAgent::assertNotPrompted(static fn (AgentPrompt $prompt): bool =>
            str_contains($prompt->prompt, $note) || str_contains((string) $prompt->agent->instructions(), $note)
        );
    }

    public function test_operators_can_note_both_outcomes_and_reviewers_see_newest_first(): void
    {
        $this->actingAs($this->operator('operator@review.test'));
        StructuredAnonymousAgent::fake(array_map(static fn (array $outcome): array => ['definition' => json_encode($outcome, JSON_THROW_ON_ERROR)], [
            ['unsupported_task' => 'CSV export is unavailable.', 'alternative_query' => 'review-queue'],
            ['missing_capability' => 'query:review-count-by-status', 'extra' => 'Private agent output'],
        ]));

        $unsupported = $this->post('/agentic-admin', ['task' => 'Export these reviews'])
            ->assertUnprocessable()->assertSee('Leave a note about this result');
        $this->post('/agentic-admin/view-notes', [
            'view_note_context' => $this->hidden($unsupported, 'view_note_context'),
            'note' => 'Explain how to export.',
        ])->assertStatus(303)->assertRedirect('/agentic-admin');
        $this->get('/agentic-admin')->assertSee('View Note saved.');
        $proposal = $this->post('/agentic-admin', ['task' => 'Count reviews by status'])
            ->assertOk()->assertSee('Leave a note about this result');
        $this->post('/agentic-admin/view-notes', [
            'view_note_context' => $this->hidden($proposal, 'view_note_context'),
            'note' => 'The proposal should mention grouping.',
        ])->assertStatus(303);

        $this->assertDatabaseCount('agentic_admin_view_notes', 2);
        $this->assertDatabaseCount('capability_proposals', 1);
        $this->actingAs($this->operator('supervisor@review.test'))->get('/agentic-admin/view-notes')->assertOk()
            ->assertSeeInOrder(['The proposal should mention grouping.', 'Explain how to export.'])
            ->assertSee('missing_capability')->assertSee('query:review-count-by-status')
            ->assertSee('unsupported_task')->assertSee('CSV export is unavailable.')->assertSee('Review queue')
            ->assertDontSee('Private agent output');
    }

    public function test_a_note_requires_an_authenticated_operator_and_an_untampered_snapshot_of_their_view(): void
    {
        $operator = $this->operator('operator@review.test');
        $this->getJson('/agentic-admin/view-notes')->assertUnauthorized();
        $this->postJson('/agentic-admin/view-notes', ['note' => 'A note'])->assertUnauthorized();
        $this->actingAs($operator);
        $view = $this->post('/agentic-admin', [
            'definition' => json_encode($this->definition(), JSON_THROW_ON_ERROR),
        ])->assertOk();
        $form = ['view_note_context' => $this->hidden($view, 'view_note_context')];

        $this->postJson('/agentic-admin/view-notes', $form + ['note' => '  '])
            ->assertUnprocessable()->assertJsonValidationErrors('note');
        $this->postJson('/agentic-admin/view-notes', $form + ['note' => str_repeat('x', 4001)])
            ->assertUnprocessable()->assertJsonValidationErrors('note');
        $this->postJson('/agentic-admin/view-notes', ['note' => 'A note'])
            ->assertUnprocessable()->assertJsonValidationErrors('view_note_context');
        $this->postJson('/agentic-admin/view-notes', [
            'view_note_context' => strrev($form['view_note_context']),
            'note' => 'A note',
        ])->assertUnprocessable();
        $this->actingAs($this->operator('supervisor@review.test'))->postJson('/agentic-admin/view-notes', $form + ['note' => 'A note'])
            ->assertNotFound();
        $this->assertDatabaseEmpty('agentic_admin_view_notes');
    }

    public function test_a_note_on_a_directly_opened_saved_view_records_its_name(): void
    {
        $operator = $this->operator('operator@review.test');
        $savedViews = $this->app->make(SavedViews::class);
        $token = $savedViews->taskToken($operator, $savedViews->taskKey('Original task'));
        $id = $savedViews->saveCurrent($operator, $token, $this->definition(), 'Morning queue');

        $view = $this->actingAs($operator)->get("/agentic-admin/saved-views/{$id}/open")->assertOk();
        $this->post('/agentic-admin/view-notes', [
            'view_note_context' => $this->hidden($view, 'view_note_context'),
            'note' => 'Show the date.',
        ])->assertStatus(303);

        $payload = $this->payload(DB::table('agentic_admin_view_notes')->sole()->payload);
        self::assertNull($payload['task']);
        self::assertSame('Morning queue', $payload['saved_view_name']);
        self::assertSame($this->definition(), $payload['definition']);
    }

    private function definition(): array
    {
        return [
            'query' => 'review-queue',
            'inputs' => ['status' => 'open'],
            'sort' => ['field' => 'title', 'direction' => 'asc'],
            'components' => [
                ['type' => 'table', 'props' => ['rows' => ['bind' => 'query.records']]],
                ['type' => 'detail', 'props' => ['record' => ['bind' => 'context.selectedRecord']]],
            ],
        ];
    }

    private function hidden(TestResponse $response, string $name): string
    {
        self::assertSame(1, preg_match('/name="'.preg_quote($name, '/').'" value="([^"]+)"/', $response->getContent(), $match));

        return html_entity_decode($match[1], ENT_QUOTES, 'UTF-8');
    }

    private function operator(string $email): Operator
    {
        return Operator::where('email', $email)->sole();
    }

    private function payload(string $encrypted): array
    {
        return json_decode(Crypt::decryptString($encrypted), true, flags: JSON_THROW_ON_ERROR);
    }
}
