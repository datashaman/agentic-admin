<?php

declare(strict_types=1);

namespace Datashaman\AgenticAdmin;

use Closure;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

final class Catalog
{
    private const BASE_BINDINGS = ['query.records', 'context.selectedRecord'];

    private const DATA_SOURCES = [...self::BASE_BINDINGS, 'query.matching'];

    /** @var array<string, Resource> */
    private array $resources = [];

    /** @var array<string, Query> */
    private array $queries = [];

    /** @var array<string, Action> */
    private array $actions = [];

    /** @var array<string, Component> */
    private array $components;

    /** @var array<string, Binding> */
    private array $bindings;

    public function __construct()
    {
        $this->components = ComponentLibrary::components();
        $this->bindings = [
            'query.records' => new Binding('records', 'Authorized records on the current Query page.', static fn (array $data): array => $data['query.records'], [], 'Query records'),
            'context.selectedRecord' => new Binding('record', 'The selected authorized record, when present.', static fn (array $data): ?array => $data['context.selectedRecord'], ['context.selectedRecord'], 'Selected record'),
        ];
    }

    public function registerResource(string $name, Resource $resource): void
    {
        $this->resources[$name] = $resource;
    }

    public function registerQuery(string $name, Query $query): void
    {
        $this->queries[$name] = $query;
    }

    public function registerComponent(string $name, Component $component): void
    {
        $this->components[$name] = $component;
    }

    public function registerAction(string $name, Action $action): void
    {
        $this->actions[$name] = $action;
    }

    public function action(string $name): Action
    {
        return $this->actions[$name]
            ?? throw ValidationException::withMessages(['action' => 'Choose a registered Action.']);
    }

    /** @param  Closure(array, Authenticatable): mixed  $resolve */
    public function registerBinding(
        string $name,
        string $shape,
        string $description,
        Closure $resolve,
        array $dependsOn = [],
        ?string $label = null,
    ): void
    {
        if (in_array($name, self::BASE_BINDINGS, true)) {
            throw new InvalidArgumentException('Built-in Bindings cannot be replaced.');
        }

        if (!in_array($shape, Binding::SHAPES, true) || !array_is_list($dependsOn)
            || array_filter($dependsOn, static fn (mixed $source): bool => !in_array($source, self::DATA_SOURCES, true)) !== []) {
            throw new InvalidArgumentException('Choose a supported Binding shape and built-in data dependencies.');
        }

        $label = trim($label ?? '');
        $label = $label !== '' ? $label : (Str::headline(Str::afterLast($name, '.')) ?: 'Data');
        $this->bindings[$name] = new Binding($shape, $description, $resolve, $dependsOn, $label);
    }

    public function binding(string $name): ?Binding
    {
        return $this->bindings[$name] ?? null;
    }

    public function hasBinding(string $name): bool
    {
        return isset($this->bindings[$name]);
    }

    public function resolveBinding(string $name, array $data, Authenticatable $operator): mixed
    {
        $binding = $this->bindings[$name];
        if (in_array('query.matching', $binding->dependsOn, true)) {
            $data['query.matching'] = clone $data['query.matching'];
        } else {
            unset($data['query.matching']);
        }

        $value = ($binding->resolve)($data, $operator);

        if (!$binding->accepts($value, $data['query.records'])) {
            throw ValidationException::withMessages(['definition.components' => "The {$name} Binding did not return {$binding->shape} for this View."]);
        }

        return $value;
    }

    public function resource(string $name): Resource
    {
        return $this->resources[$name];
    }

    public function query(string $name): Query
    {
        return $this->queries[$name]
            ?? throw ValidationException::withMessages(['definition.query' => 'The requested Query is unavailable.']);
    }

    public function component(string $name): Component
    {
        return $this->components[$name]
            ?? throw ValidationException::withMessages(['definition.components' => 'A requested Component is unavailable.']);
    }

    /** @return array<string, mixed> */
    public function describe(): array
    {
        $queries = [];

        foreach ($this->queries as $name => $query) {
            $queries[$name] = [
                'label' => $query->label,
                'resource' => $query->resource,
                'filters' => array_map(fn (array $filter) => [
                    'label' => $filter['label'],
                    'options' => $filter['options'] ?? null,
                ], $query->filters),
                'sort' => $this->resource($query->resource)->sortOptions(),
            ];
        }

        return [
            'grammar' => ViewGrammar::describe(),
            'resources' => array_map(fn (Resource $resource) => [
                'fields' => $resource->describeFields(),
            ], $this->resources),
            'queries' => $queries,
            'actions' => array_map(fn (Action $action) => [
                'label' => $action->label,
                'resource' => $action->resource,
                'arguments' => array_keys($action->rules),
            ], $this->actions),
            'bindings' => array_map(fn (Binding $binding) => [
                'shape' => $binding->shape,
                'label' => $binding->label,
                'description' => $binding->description,
                'dependsOn' => $binding->dependsOn,
            ], $this->bindings),
            'components' => array_map(fn (Component $component) => [
                'inputs' => $component->inputs,
                'childSlots' => $component->acceptsChildren ? ['children'] : [],
                'maxChildren' => $component->acceptsChildren ? min(ViewGrammar::MAX_CHILDREN, $component->maxChildren) : 0,
                'interactions' => $component->action === null
                    ? $component->interactions
                    : [...$component->interactions, 'request-action'],
                'action' => $component->action,
            ], $this->components),
        ];
    }
}
