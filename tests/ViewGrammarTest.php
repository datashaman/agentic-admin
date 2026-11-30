<?php

declare(strict_types=1);

namespace Tests;

use Datashaman\AgenticAdmin\Catalog;
use Datashaman\AgenticAdmin\Component;
use Datashaman\AgenticAdmin\Query;
use Datashaman\AgenticAdmin\Resource;
use Datashaman\AgenticAdmin\Workspace;
use DOMDocument;
use DOMXPath;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Testing\TestResponse;
use ReviewQueue\Operator;
use ReviewQueue\Review;

final class ViewGrammarTest extends TestCase
{
    private Catalog $catalog;

    private Operator $operator;

    protected function setUp(): void
    {
        parent::setUp();
        Artisan::call('migrate', ['--force' => true]);
        $this->catalog = $this->app->make(Catalog::class);
        $this->operator = Operator::create([
            'name' => 'Reviewer', 'email' => 'grammar@review.test', 'team' => 'Operations', 'password' => 'unused',
        ]);
        $this->actingAs($this->operator);
    }

    public function createApplication(): Application
    {
        $app = require __DIR__.'/../examples/review-queue/bootstrap/app.php';
        $app->make(Kernel::class)->bootstrap();

        return $app;
    }

    public function test_catalog_explains_composition_and_its_examples_validate(): void
    {
        $this->catalog->registerResource('examples', $this->resource(['name' => 'Name', 'status' => 'Status']));
        $this->catalog->registerQuery('example-items', new Query('examples', 'Example items', [], static function (): void {}));
        $this->catalog->registerBinding('items.summary', 'metrics', 'Example overview.', static fn (): array => []);

        $description = $this->getJson('/agentic-admin/catalog')->assertOk()
            ->assertJsonPath('grammar.limits', ['nodes' => 24, 'depth' => 5, 'siblings' => 12])
            ->assertJsonPath('components.columns.maxChildren', 2)
            ->assertJsonPath('components.columns.inputs.ratio.options', ['equal', '2:1', '1:2', '3:1', '1:3'])
            ->assertJsonPath('resources.examples.fields.status.format', 'text')
            ->json();
        self::assertSame('records', $description['bindings']['query.records']['shape']);
        self::assertSame(['context.selectedRecord'], $description['bindings']['context.selectedRecord']['dependsOn']);
        self::assertSame('Example overview.', $description['bindings']['items.summary']['description']);
        foreach ($description['components'] as $component) {
            foreach ($component['inputs'] as $input) {
                self::assertNotEmpty($input['description']);
            }
        }

        $workspace = $this->app->make(Workspace::class);
        foreach ($description['grammar']['examples'] as $example) {
            self::assertSame($example, $workspace->validateDefinition($example));
        }
    }

    public function test_every_primitive_renders_through_the_workspace(): void
    {
        $this->catalog->registerResource('reviews', $this->resource([
            'title' => 'Review', 'summary' => 'Summary', 'status' => ['label' => 'Status', 'format' => 'enum', 'labels' => ['open' => 'Open review']],
            'created_at' => ['label' => 'Opened', 'format' => 'datetime'],
        ], static fn (Review $review): string => '/reviews/'.$review->id));
        $record = $this->review();
        $record->forceFill(['created_at' => Carbon::parse('2025-05-01 08:00:00', 'UTC')])->save();
        $this->catalog->registerBinding('review.metrics', 'metrics', 'Visible count.', static fn (array $data): array => [
            ['label' => 'Visible reviews', 'value' => count($data['query.records']), 'tone' => 'success'],
        ]);
        $this->catalog->registerBinding('review.series', 'series', 'Work breakdown.', static fn (): array => [
            ['label' => 'Processed', 'value' => 8], ['label' => 'Backlog', 'value' => -2],
        ]);
        $this->catalog->registerBinding('review.events', 'events', 'Recent changes.', static fn (): array => [
            ['at' => Carbon::parse('2025-05-02 13:45:00', 'UTC'), 'title' => 'Review opened', 'tone' => 'info', 'detail' => 'Operator assigned.'],
        ]);

        $response = $this->show([[
            'type' => 'section', 'props' => ['title' => 'Work queue', 'description' => 'Review tasks for your team.'],
            'children' => [
                ['type' => 'heading', 'props' => ['text' => 'Current work']],
                ['type' => 'text', 'props' => ['body' => '<b>Workspace text</b>']],
                ['type' => 'callout', 'props' => ['tone' => 'warning', 'title' => 'Heads up', 'body' => 'Read before reviewing.']],
                ['type' => 'stats', 'props' => ['metrics' => ['bind' => 'review.metrics']]],
                ['type' => 'stack', 'props' => ['gap' => 'large'], 'children' => [[
                    'type' => 'columns', 'props' => ['ratio' => '1:2'], 'children' => [
                        ['type' => 'list', 'props' => ['rows' => ['bind' => 'query.records'], 'primary' => 'title', 'secondary' => 'summary', 'badge' => 'status']],
                        ['type' => 'detail', 'props' => ['record' => ['bind' => 'context.selectedRecord'], 'fields' => ['status', 'created_at'], 'layout' => 'two-column']],
                    ],
                ]]],
                ['type' => 'table', 'props' => ['rows' => ['bind' => 'query.records'], 'columns' => ['title', 'status'], 'density' => 'compact']],
                ['type' => 'grid', 'props' => ['minWidth' => 'wide'], 'children' => [
                    ['type' => 'panel', 'props' => ['title' => 'Counts'], 'children' => [
                        ['type' => 'heading', 'props' => ['text' => 'By group']],
                        ['type' => 'bar-chart', 'props' => ['series' => ['bind' => 'review.series']]],
                    ]],
                    ['type' => 'disclosure', 'props' => ['title' => 'Activity', 'open' => true], 'children' => [
                        ['type' => 'timeline', 'props' => ['events' => ['bind' => 'review.events']]],
                    ]],
                ]],
                ['type' => 'divider'],
            ],
        ]], ['selected_record' => (string) $record->id])->assertOk()
            ->assertSee('<b>Workspace text</b>')->assertDontSee('<b>Workspace text</b>', false)
            ->assertSee('Read before reviewing.')->assertSee('Visible reviews')->assertSee('Operator assigned.')
            ->assertSee('2025-05-01 08:00 UTC');

        $dom = $this->html($response);
        self::assertSame('Work queue', $dom->evaluate('string(//h2[.="Work queue"])'));
        self::assertSame('Current work', $dom->evaluate('string(//h3[.="Current work"])'));
        self::assertSame('Counts', $dom->evaluate('string(//h3[.="Counts"])'));
        self::assertSame('By group', $dom->evaluate('string(//h4[.="By group"])'));
        self::assertSame(1.0, $dom->evaluate('count(//details[@open]/summary[.="Activity"])'));
        self::assertSame(1.0, $dom->evaluate('count(//hr[@class="component-divider"])'));
        self::assertSame('Open review', $dom->evaluate('string(//span[@class="record-badge"])'));
        self::assertSame(2.0, $dom->evaluate('count(//a[@href="/reviews/'.$record->id.'" and .="Open"])'));
        self::assertSame('Status', $dom->evaluate('string(//table[@class="density-compact"]//th[2])'));
        self::assertSame(1.0, $dom->evaluate('count(//table[@class="density-compact"]//td[1]/button[@aria-pressed="true"])'));
        self::assertSame(1.0, $dom->evaluate('count(//li[@class="selected"]//button[@aria-pressed="true"])'));
        self::assertSame(1.0, $dom->evaluate('count(//dl[contains(@class, "record-detail--two-column")]//dd[.="Open review"])'));
        self::assertSame(1.0, $dom->evaluate('count(//table[@class="bar-chart"]//th[@scope="row" and .="Backlog"]/following-sibling::td//span[.="-2"])'));
        self::assertSame('2025-05-02T13:45:00+00:00', $dom->evaluate('string(//time[@datetime]/@datetime)'));
    }

    public function test_selection_requires_a_selector_and_a_consumer_at_any_depth(): void
    {
        $record = $this->review();
        $table = ['type' => 'table', 'props' => ['rows' => ['bind' => 'query.records']]];
        $detail = ['type' => 'detail', 'props' => ['record' => ['bind' => 'context.selectedRecord']]];
        $this->show([$table])->assertOk()->assertSee($record->title)
            ->assertDontSee('name="selected_record"', false)->assertDontSee('>Inspect<', false);
        $this->show([$detail], json: true)->assertUnprocessable()
            ->assertJsonValidationErrors('definition.components')->assertJsonFragment([
                'message' => 'A Component that uses the selected record requires a selector such as a table or list in the same View.',
            ]);

        $this->catalog->registerBinding('review.selection', 'metrics', 'Selected review summary.', static fn (array $data): array =>
            $data['context.selectedRecord'] === null ? [] : [['label' => 'Selected review summary', 'value' => 'Ready']],
            ['context.selectedRecord']);
        $consumer = ['type' => 'panel', 'children' => [
            ['type' => 'stats', 'props' => ['metrics' => ['bind' => 'review.selection']]],
        ]];
        $this->show([$consumer], json: true)->assertUnprocessable()->assertJsonValidationErrors('definition.components');
        $this->show([$table, $consumer])->assertOk()->assertSee('name="selected_record"', false)
            ->assertSee('aria-pressed="false"', false)->assertDontSee('>Inspect<', false);
        $this->show([$table, $consumer], ['selected_record' => (string) $record->id])->assertOk()
            ->assertSee('aria-pressed="true"', false)->assertSee('Selected review summary')->assertDontSee('>Selected<', false);

        $this->catalog->registerBinding('review.first', 'record', 'First authorized review.', static fn (array $data): ?array =>
            $data['query.records'][0] ?? null);
        $detail['props']['record']['bind'] = 'review.first';
        $this->show([$detail])->assertOk()->assertSee($record->title)->assertDontSee('Select a record');
    }

    public function test_literal_inputs_and_limits_are_validated(): void
    {
        $this->catalog->registerComponent('typed', new Component('agentic-admin::components.divider', [
            'short' => ['type' => 'string'], 'long' => ['type' => 'text'],
            'size' => ['type' => 'integer', 'min' => 0, 'max' => 4], 'expanded' => ['type' => 'boolean'],
            'mode' => ['type' => 'enum', 'options' => ['compact', 'full']],
            'field' => ['type' => 'field'], 'fields' => ['type' => 'fields'], 'tone' => ['type' => 'tone'],
        ]));
        $props = [
            'short' => str_repeat('x', 120), 'long' => str_repeat('é', 500), 'size' => 4, 'expanded' => false,
            'mode' => 'compact', 'field' => 'title', 'fields' => ['status', 'title'], 'tone' => 'danger',
        ];
        $this->show([['type' => 'typed', 'props' => $props]])->assertOk();
        foreach ([
            ['short' => str_repeat('x', 121)], ['long' => str_repeat('é', 501)], ['size' => 5], ['size' => -1], ['size' => '4'],
            ['expanded' => 0], ['mode' => 'wide'], ['field' => 'unregistered'], ['fields' => ['title', 'unregistered']],
            ['fields' => ['title', 'title']], ['fields' => array_fill(0, 13, 'title')], ['fields' => ['one' => 'title']],
            ['tone' => 'alert'], ['fields' => ['bind' => 'query.records']],
        ] as $invalid) {
            $this->show([['type' => 'typed', 'props' => array_replace($props, $invalid)]], json: true)
                ->assertUnprocessable()->assertJsonValidationErrors('definition.components');
        }
        $leaf = ['type' => 'divider'];
        $this->show([['type' => 'columns', 'children' => [$leaf, $leaf, $leaf]]], json: true)
            ->assertUnprocessable()->assertJsonValidationErrors('definition.components');
        $this->show([['type' => 'heading', 'props' => ['text' => 'Title', 'level' => 1]]], json: true)
            ->assertUnprocessable()->assertJsonValidationErrors('definition.components');
        $tooDeep = $leaf;
        for ($level = 0; $level < 5; $level++) {
            $tooDeep = ['type' => 'stack', 'children' => [$tooDeep]];
        }
        $this->show([$tooDeep], json: true)->assertUnprocessable()->assertJsonValidationErrors('definition.components');
        $branch = ['type' => 'stack', 'children' => array_fill(0, 12, $leaf)];
        $this->show([$branch, $branch], json: true)->assertUnprocessable()->assertJsonValidationErrors('definition.components');
    }

    public function test_selection_and_pagination_target_the_component_that_submitted(): void
    {
        $first = $this->review();
        for ($i = 0; $i < 25; $i++) {
            $this->review();
        }
        $components = [['type' => 'stack', 'children' => [
            ['type' => 'table', 'props' => ['rows' => ['bind' => 'query.records']]],
            ['type' => 'list', 'props' => ['rows' => ['bind' => 'query.records'], 'primary' => 'title']],
            ['type' => 'detail', 'props' => ['record' => ['bind' => 'context.selectedRecord']]],
        ]]];

        $selected = $this->html($this->show($components, ['selected_record' => (string) $first->id])->assertOk());
        $nextPage = $this->html($this->show($components, ['go_to_page' => 2])->assertOk());
        foreach (['0.0', '0.1'] as $path) {
            $id = 'component-'.$path;
            $section = '//section[@id="'.$id.'"]';
            $action = route('agentic-admin.index').'#'.$id;
            self::assertSame('-1', $selected->evaluate('string('.$section.'/@tabindex)'));
            self::assertSame($action, $selected->evaluate('string('.$section.'//button[@name="selected_record" and @aria-pressed="true"]/@formaction)'));
            self::assertSame($action, $selected->evaluate('string('.$section.'//button[@name="go_to_page" and @value="2"]/@formaction)'));
            self::assertSame($action, $nextPage->evaluate('string('.$section.'//button[@name="go_to_page" and @value="1"]/@formaction)'));
        }
    }

    public function test_aggregate_bindings_receive_all_filtered_records_within_the_operator_scope(): void
    {
        for ($i = 0; $i < 26; $i++) {
            $this->review();
        }
        $this->review()->update(['status' => 'closed']);
        $other = Operator::create([
            'name' => 'Other', 'email' => 'other-grammar@review.test', 'team' => 'Operations', 'password' => 'unused',
        ]);
        $this->review()->update(['status' => 'closed', 'operator_id' => $other->id]);
        $this->catalog->registerBinding('review.empty', 'metrics', 'Checks isolation between resolvers.', static function (array $data): array {
            $count = $data['query.matching']->where('title', 'No such review')->orWhere('status', 'closed')->count();

            return [['label' => 'Matching closed reviews', 'value' => $count]];
        }, ['query.matching']);
        $this->catalog->registerBinding('review.matchingCount', 'metrics', 'All matching reviews.', static function (array $data): array {
            $matching = $data['query.matching'];
            self::assertInstanceOf(Builder::class, $matching);
            self::assertNull($matching->getQuery()->orders);
            self::assertNull($matching->getQuery()->limit);

            return [['label' => 'Matching reviews', 'value' => $matching->count()]];
        }, ['query.matching']);
        $components = [
            ['type' => 'stats', 'props' => ['metrics' => ['bind' => 'review.empty']]],
            ['type' => 'stats', 'props' => ['metrics' => ['bind' => 'review.matchingCount']]],
        ];

        foreach (['open' => 26, 'closed' => 1] as $status => $count) {
            $view = $this->html($this->show($components, [
                'inputs' => ['status' => $status], 'apply_filters' => '1',
                'sort' => ['field' => 'title', 'direction' => 'desc'],
            ])->assertOk());
            self::assertSame((string) $count, $view->evaluate('string(//dt[.="Matching reviews"]/following-sibling::dd)'));
            self::assertSame($status === 'closed' ? '1' : '0', $view->evaluate('string(//dt[.="Matching closed reviews"]/following-sibling::dd)'));
        }
    }

    public function test_untitled_data_displays_use_binding_labels_and_keep_explicit_titles(): void
    {
        foreach (['metrics' => 'Review totals', 'series' => 'Reviews by team', 'events' => 'Recent activity'] as $shape => $label) {
            $this->catalog->registerBinding('review.'.$shape, $shape, 'Review visibility example.', static fn (): array => [], label: $label);
        }
        $this->catalog->registerBinding('review.openCounts', 'metrics', 'Older registration.', static function (array $data): array {
            self::assertArrayNotHasKey('query.matching', $data);

            return [];
        });
        $catalog = $this->getJson('/agentic-admin/catalog')->assertOk()->json();
        self::assertSame('Reviews by team', $catalog['bindings']['review.series']['label']);
        $view = $this->show([
            ['type' => 'stats', 'props' => ['metrics' => ['bind' => 'review.metrics']]],
            ['type' => 'bar-chart', 'props' => ['series' => ['bind' => 'review.series']]],
            ['type' => 'timeline', 'props' => ['events' => ['bind' => 'review.events'], 'title' => ' ']],
            ['type' => 'stats', 'props' => ['metrics' => ['bind' => 'review.openCounts'], 'title' => 'Open review totals']],
            ['type' => 'stats', 'props' => ['metrics' => ['bind' => 'review.openCounts']]],
        ])->assertOk();

        $document = $this->html($view);
        foreach (['Review totals', 'Reviews by team', 'Recent activity', 'Open review totals', 'Open Counts'] as $title) {
            self::assertSame($title, $document->evaluate('string(//h2[.="'.$title.'"])'));
        }
    }

    public function test_bindings_enforce_shape_and_cannot_introduce_records_outside_the_query_page(): void
    {
        $record = $this->review();
        $this->catalog->registerBinding('review.subset', 'records', 'One row.', static fn (array $data): array => [$data['query.records'][0]]);
        $table = ['type' => 'table', 'props' => ['rows' => ['bind' => 'review.subset']]];
        $this->show([$table])->assertOk()->assertSee($record->title);
        $this->show([['type' => 'stats', 'props' => ['metrics' => ['bind' => 'review.subset']]]], json: true)
            ->assertUnprocessable()->assertJsonValidationErrors('definition.components');

        foreach ([
            ['not-a-record', 'record', 'detail', 'record', ['key' => 'hidden', 'fields' => ['title' => 'Hidden']]],
            ['not-records', 'records', 'table', 'rows', [['key' => 'hidden', 'fields' => ['title' => 'Hidden']]]],
            ['not-metrics', 'metrics', 'stats', 'metrics', [['label' => 'Unsafe', 'value' => ['array']]]],
            ['not-series', 'series', 'bar-chart', 'series', [['label' => 'Unsafe', 'value' => INF]]],
            ['not-events', 'events', 'timeline', 'events', [['title' => 'Unsafe', 'at' => [], 'tone' => 'danger']]],
        ] as [$name, $shape, $component, $input, $value]) {
            $this->catalog->registerBinding($name, $shape, 'Invalid resolver output.', static fn (): array => $value);
            $this->show([['type' => $component, 'props' => [$input => ['bind' => $name]]]], json: true)
                ->assertUnprocessable()->assertJsonValidationErrors('definition.components')->assertDontSee('Hidden');
        }
    }

    public function test_resource_presentation_formats_authorized_values_and_only_emits_safe_links(): void
    {
        $record = $this->review()->forceFill([
            'created_at' => Carbon::parse('2025-05-02 13:45:00', 'UTC'),
            'total' => 1234.5, 'completion' => 0.425, 'active' => false, 'resolution' => null,
        ]);
        $fields = [
            'title' => 'Review',
            'status' => ['label' => 'Status', 'format' => 'enum', 'labels' => ['open' => 'Open review']],
            'created_at' => ['label' => 'Opened', 'format' => 'datetime'],
            'total' => ['label' => 'Total', 'format' => 'number'],
            'completion' => ['label' => 'Completion', 'format' => 'percent'],
            'active' => ['label' => 'Active', 'format' => 'boolean'],
            'resolution' => 'Resolution',
        ];
        $resource = $this->resource($fields, static fn (): string => 'javascript:alert(1)');
        $projected = $resource->project($record, $this->operator);
        self::assertSame([
            'title' => $record->title, 'status' => 'Open review', 'created_at' => '2025-05-02 13:45 UTC',
            'total' => '1,234.5', 'completion' => '42.5%', 'active' => 'No', 'resolution' => '—',
        ], $projected['display']);
        self::assertSame('open', $projected['fields']['status']);
        self::assertArrayNotHasKey('url', $projected);
        self::assertArrayNotHasKey('internal_note', $projected['display']);
        $this->catalog->registerResource('reviews', $resource);
        $this->getJson('/agentic-admin/catalog')->assertOk()
            ->assertJsonPath('resources.reviews.fields.created_at.format', 'datetime')
            ->assertJsonMissingPath('resources.reviews.fields.status.labels')
            ->assertDontSee($record->title);
    }

    private function show(array $components, array $form = [], bool $json = false): TestResponse
    {
        $form['definition'] = json_encode(['query' => 'review-queue', 'inputs' => [], 'components' => $components], JSON_THROW_ON_ERROR);

        return $json ? $this->postJson('/agentic-admin', $form) : $this->post('/agentic-admin', $form);
    }

    private function resource(array $fields, ?\Closure $link = null): Resource
    {
        return new Resource(
            Review::class,
            $fields,
            array_keys($fields),
            static fn (Builder $records, Operator $operator) => $records->where('operator_id', $operator->id),
            static fn (): array => array_keys($fields),
            $link,
        );
    }

    private function review(): Review
    {
        return Review::create([
            'operator_id' => $this->operator->id, 'title' => 'Supplier check', 'status' => 'open',
            'summary' => 'Confirm the supplier.', 'internal_note' => 'Supervisor only.',
        ]);
    }

    private function html(TestResponse $response): DOMXPath
    {
        $dom = new DOMDocument();
        $dom->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);

        return new DOMXPath($dom);
    }
}
