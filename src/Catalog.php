<?php

declare(strict_types=1);

namespace Datashaman\AgenticAdmin;

use Closure;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Validation\ValidationException;

final class Catalog
{
    private const BASE_BINDINGS = ['query.records', 'context.selectedRecord'];

    /** @var array<string, Resource> */
    private array $resources = [];

    /** @var array<string, Query> */
    private array $queries = [];

    /** @var array<string, Action> */
    private array $actions = [];

    /** @var array<string, Component> */
    private array $components;

    /** @var array<string, Closure(array, Authenticatable): mixed> */
    private array $bindings = [];

    public function __construct()
    {
        $this->components = [
            'stack' => new Component('agentic-admin::components.stack', acceptsChildren: true),
            'table' => new Component('agentic-admin::components.table', [
                'title' => ['type' => 'string'],
                'rows' => ['type' => 'records', 'required' => true, 'binding' => 'query.records'],
            ], interactions: ['select-record']),
            'detail' => new Component('agentic-admin::components.detail', [
                'title' => ['type' => 'string'],
                'record' => ['type' => 'record', 'required' => true, 'binding' => 'context.selectedRecord'],
            ]),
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
    public function registerBinding(string $name, Closure $resolve): void
    {
        $this->bindings[$name] = $resolve;
    }

    public function hasBinding(string $name): bool
    {
        return in_array($name, self::BASE_BINDINGS, true) || isset($this->bindings[$name]);
    }

    public function resolveBinding(string $name, array $data, Authenticatable $operator): mixed
    {
        return array_key_exists($name, $data)
            ? $data[$name]
            : ($this->bindings[$name])($data, $operator);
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
            'queries' => $queries,
            'actions' => array_map(fn (Action $action) => [
                'label' => $action->label,
                'resource' => $action->resource,
                'arguments' => array_keys($action->rules),
            ], $this->actions),
            'components' => array_map(fn (Component $component) => [
                'inputs' => $component->inputs,
                'childSlots' => $component->acceptsChildren ? ['children'] : [],
                'interactions' => $component->action === null
                    ? $component->interactions
                    : [...$component->interactions, 'request-action'],
                'action' => $component->action,
            ], $this->components),
        ];
    }
}
