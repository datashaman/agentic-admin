<?php

declare(strict_types=1);

namespace Datashaman\AgenticAdmin;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final readonly class Workspace
{
    public function __construct(private Catalog $catalog) {}

    /** @return array<string, mixed> */
    public function validateDefinition(array $definition): array
    {
        return $this->inspectDefinition($definition)[0];
    }

    /** @return array{array<string, mixed>, bool} */
    private function inspectDefinition(array $definition): array
    {
        Validator::validate(['definition' => $definition], [
            'definition' => 'required|array:query,inputs,sort,components',
            'definition.query' => 'required|string',
            'definition.inputs' => 'present|array',
            'definition.sort' => 'nullable|array:field,direction',
            'definition.components' => 'required|array|list|max:'.ViewGrammar::MAX_CHILDREN,
        ]);

        $query = $this->catalog->query($definition['query']);
        $resource = $this->catalog->resource($query->resource);
        $definition['inputs'] = $this->validateInputs($definition['inputs'], $query);
        $sort = $definition['sort'] ?? null;

        if ($sort !== null) {
            Validator::validate(['sort' => $sort], [
                'sort.field' => ['required', 'string', Rule::in(array_keys($resource->sortOptions()))],
                'sort.direction' => 'required|in:asc,desc',
            ]);
        }

        $requirements = ['count' => 0, 'selector' => false, 'consumer' => false];
        $this->validateComponents($definition['components'], $resource, $requirements);

        if ($requirements['consumer'] && !$requirements['selector']) {
            $this->invalidComponent('A Component that uses the selected record requires a selector such as a table or list in the same View.');
        }

        return [$definition, $requirements['consumer']];
    }

    /** @return array<string, mixed> */
    public function resolve(array $definition, Authenticatable $operator, ?string $selected, int $page): array
    {
        [$definition, $selectable] = $this->inspectDefinition($definition);
        $query = $this->catalog->query($definition['query']);
        $resource = $this->catalog->resource($query->resource);
        $sort = $definition['sort'] ?? null;

        $model = $resource->model;
        $visible = $resource->visibleTo($operator);
        $matching = $model::query();
        ($query->apply)($matching, $definition['inputs']);

        $key = $visible->getModel()->getQualifiedKeyName();

        // Keep the Query's predicates separate from the Resource's visibility scope.
        $filtered = $model::query()
            ->whereIn($key, $visible->select($key)->toBase())
            ->whereIn($key, $matching->select($key)->toBase());

        $records = clone $filtered;
        if ($sort !== null) {
            $records->orderBy($records->qualifyColumn($sort['field']), $sort['direction']);
        }

        $results = $records->orderBy($key)->simplePaginate(25, ['*'], 'page', $page);
        $rows = $results->getCollection()->map(fn (Model $record) => $resource->project($record, $operator))->values();
        $record = $selected === null ? null : $rows->firstWhere('key', '===', $selected);

        $fields = array_intersect_key(
            $resource->fields,
            $rows->reduce(fn (array $visible, array $row) => $visible + $row['fields'], []),
        );

        $bindings = [];
        // Keep extra aggregate predicates inside the authorized, filtered set.
        $table = Str::afterLast($visible->getModel()->getTable(), '.');
        $aggregate = $visible->getModel()->newInstance()->setTable($table)
            ->newQueryWithoutScopes()->fromSub($filtered->toBase(), $table);

        return [
            'definition' => $definition,
            'filters' => $query->filters,
            'sortOptions' => $resource->sortOptions(),
            'fields' => $fields,
            'selectable' => $selectable,
            'selected' => $record['key'] ?? null,
            'selectionUnavailable' => $selected !== null && $record === null,
            'page' => $page,
            'hasMore' => $results->hasMorePages(),
            'components' => $this->bind($definition['components'], [
                'query.records' => $rows->all(),
                'query.matching' => $aggregate,
                'context.selectedRecord' => $record,
            ], $operator, $bindings),
        ];
    }

    /** @return array<string, mixed> */
    private function validateInputs(array $inputs, Query $query): array
    {
        $names = array_keys($query->filters);
        $rules = ['inputs' => $names === [] ? 'present|array|size:0' : 'present|array:'.implode(',', $names)];

        foreach ($query->filters as $name => $filter) {
            $rules['inputs.'.$name] = $filter['rules'];
        }

        $validated = Validator::validate(['inputs' => $inputs], $rules)['inputs'];

        foreach ($validated as $name => $value) {
            if ($value !== null && (!is_scalar($value) || (is_float($value) && !is_finite($value)))) {
                throw ValidationException::withMessages(['inputs.'.$name => 'Provide a single filter value.']);
            }
        }

        return $validated;
    }

    private function validateComponents(array $nodes, Resource $resource, array &$requirements, int $depth = 1): void
    {
        foreach ($nodes as $node) {
            if (++$requirements['count'] > ViewGrammar::MAX_NODES || $depth > ViewGrammar::MAX_DEPTH) {
                $this->invalidComponent('Use at most 24 Components and five levels.');
            }

            Validator::validate(['component' => $node], [
                'component' => 'required|array:type,props,children',
                'component.type' => 'required|string',
                'component.props' => 'sometimes|array',
                'component.children' => 'sometimes|array|list|max:'.ViewGrammar::MAX_CHILDREN,
            ]);

            $component = $this->catalog->component($node['type']);
            $requirements['selector'] = $requirements['selector'] || in_array('select-record', $component->interactions, true);
            $props = $node['props'] ?? [];
            $children = $node['children'] ?? [];

            if (array_diff_key($props, $component->inputs) !== [] || (!$component->acceptsChildren && array_key_exists('children', $node))) {
                $this->invalidComponent('Use the inputs and child slots defined in the Component Catalog.');
            }

            if (count($children) > $component->maxChildren) {
                $this->invalidComponent("The {$node['type']} Component accepts at most {$component->maxChildren} children.");
            }

            foreach ($component->inputs as $name => $input) {
                if (!array_key_exists($name, $props)) {
                    if ($input['required'] ?? false) {
                        $this->invalidComponent("The {$node['type']} Component requires {$name}.");
                    }

                    continue;
                }

                $value = $props[$name];
                $bindingName = $this->bindingName($value);
                if ($bindingName !== null) {
                    $binding = $this->catalog->binding($bindingName);
                    $valid = $binding !== null && ($input['accepts'] ?? null) === $binding->shape;
                    $requirements['consumer'] = $requirements['consumer'] || in_array('context.selectedRecord', $binding?->dependsOn ?? [], true);
                } else {
                    $valid = $this->validLiteral($value, $input, $resource->fields);
                }

                if (!$valid) {
                    $this->invalidComponent("The {$node['type']} Component has an invalid {$name} input.");
                }
            }

            $this->validateComponents($children, $resource, $requirements, $depth + 1);
        }
    }

    private function validLiteral(mixed $value, array $input, array $fields): bool
    {
        return match ($input['type'] ?? null) {
            'string' => is_string($value) && mb_strlen($value) <= 120,
            'text' => is_string($value) && mb_strlen($value) <= 500,
            'integer' => is_int($value) && $value >= ($input['min'] ?? PHP_INT_MIN) && $value <= ($input['max'] ?? PHP_INT_MAX),
            'boolean' => is_bool($value),
            'enum' => in_array($value, $input['options'] ?? [], true),
            'field' => is_string($value) && isset($fields[$value]),
            'fields' => is_array($value) && array_is_list($value) && count($value) >= 1 && count($value) <= 12
                && array_filter($value, static fn (mixed $field): bool => !is_string($field) || !isset($fields[$field])) === []
                && count(array_unique($value)) === count($value),
            'tone' => in_array($value, Component::TONES, true),
            default => false,
        };
    }

    private function bindingName(mixed $value): ?string
    {
        return is_array($value) && array_keys($value) === ['bind'] && is_string($value['bind']) ? $value['bind'] : null;
    }

    private function invalidComponent(string $message): never
    {
        throw ValidationException::withMessages(['definition.components' => $message]);
    }

    private function bind(array $nodes, array $data, Authenticatable $operator, array &$bindings, string $prefix = ''): array
    {
        $components = [];

        foreach ($nodes as $index => $node) {
            $path = $prefix.$index;
            $props = $node['props'] ?? [];
            $bindingLabels = [];
            $consumesSelection = false;
            foreach ($props as $input => &$value) {
                $name = $this->bindingName($value);
                if ($name !== null) {
                    if (!array_key_exists($name, $bindings)) {
                        $bindings[$name] = $this->catalog->resolveBinding($name, $data, $operator);
                    }

                    $value = $bindings[$name];
                    $binding = $this->catalog->binding($name);
                    $bindingLabels[$input] = $binding->label;
                    $consumesSelection = $consumesSelection || in_array('context.selectedRecord', $binding->dependsOn, true);
                }
            }
            unset($value);

            $components[] = [
                'template' => $this->catalog->component($node['type'])->template,
                'path' => $path,
                'props' => $props,
                'bindingLabels' => $bindingLabels,
                'consumesSelection' => $consumesSelection,
                'children' => $this->bind($node['children'] ?? [], $data, $operator, $bindings, $path.'.'),
            ];
        }

        return $components;
    }
}
