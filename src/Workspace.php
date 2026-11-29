<?php

declare(strict_types=1);

namespace Datashaman\AgenticAdmin;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final readonly class Workspace
{
    public function __construct(private Catalog $catalog) {}

    /** @return array<string, mixed> */
    public function validateDefinition(array $definition): array
    {
        Validator::validate(['definition' => $definition], [
            'definition' => 'required|array:query,inputs,sort,components',
            'definition.query' => 'required|string',
            'definition.inputs' => 'present|array',
            'definition.sort' => 'nullable|array:field,direction',
            'definition.components' => 'required|array|list|max:12',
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

        $componentCount = 0;
        $this->validateComponents($definition['components'], $componentCount);

        return $definition;
    }

    /** @return array<string, mixed> */
    public function resolve(array $definition, Authenticatable $operator, ?string $selected, int $page): array
    {
        $definition = $this->validateDefinition($definition);
        $query = $this->catalog->query($definition['query']);
        $resource = $this->catalog->resource($query->resource);
        $sort = $definition['sort'] ?? null;

        $model = $resource->model;
        $visible = $resource->visibleTo($operator);
        $matching = $model::query();
        ($query->apply)($matching, $definition['inputs']);

        $key = $visible->getModel()->getQualifiedKeyName();

        // Keep the Query's predicates separate from the Resource's visibility scope.
        $records = $model::query()
            ->whereIn($key, $visible->select($key)->toBase())
            ->whereIn($key, $matching->select($key)->toBase());

        if ($sort !== null) {
            $records->orderBy($records->qualifyColumn($sort['field']), $sort['direction']);
        }

        $results = $records->orderBy($key)->simplePaginate(25, ['*'], 'page', $page);
        $rows = $results->getCollection()->map(fn (Model $record) => $resource->project($record, $operator));
        $record = $selected === null ? null : $rows->firstWhere('key', '===', $selected);

        $fields = array_intersect_key(
            $resource->fields,
            $rows->reduce(fn (array $visible, array $row) => $visible + $row['fields'], []),
        );

        return [
            'definition' => $definition,
            'filters' => $query->filters,
            'sortOptions' => $resource->sortOptions(),
            'fields' => $fields,
            'selected' => $record['key'] ?? null,
            'selectionUnavailable' => $selected !== null && $record === null,
            'page' => $page,
            'hasMore' => $results->hasMorePages(),
            'components' => $this->bind($definition['components'], [
                'query.records' => $rows->all(),
                'context.selectedRecord' => $record,
            ], $operator),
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

    private function validateComponents(array $nodes, int &$count, int $depth = 0): void
    {
        foreach ($nodes as $node) {
            if (++$count > 24 || $depth > 4) {
                $this->invalidComponent('Use at most 24 Components and five levels.');
            }

            Validator::validate(['component' => $node], [
                'component' => 'required|array:type,props,children',
                'component.type' => 'required|string',
                'component.props' => 'sometimes|array',
                'component.children' => 'sometimes|array|list|max:12',
            ]);

            $component = $this->catalog->component($node['type']);
            $props = $node['props'] ?? [];
            $children = $node['children'] ?? [];

            if (array_diff_key($props, $component->inputs) !== [] || (!$component->acceptsChildren && array_key_exists('children', $node))) {
                $this->invalidComponent('Use the inputs and child slots defined in the Component Catalog.');
            }

            foreach ($component->inputs as $name => $input) {
                if (!array_key_exists($name, $props)) {
                    if ($input['required'] ?? false) {
                        $this->invalidComponent("The {$node['type']} Component requires {$name}.");
                    }

                    continue;
                }

                $value = $props[$name];
                $valid = is_array($value)
                    ? isset($input['binding']) && $value === ['bind' => $input['binding']] && $this->catalog->hasBinding($input['binding'])
                    : match ($input['type']) {
                        'string' => is_string($value) && mb_strlen($value) <= 120,
                        'integer' => is_int($value),
                        'boolean' => is_bool($value),
                        default => false,
                    };

                if (!$valid) {
                    $this->invalidComponent("The {$node['type']} Component has an invalid {$name} input.");
                }
            }

            $this->validateComponents($children, $count, $depth + 1);
        }
    }

    private function invalidComponent(string $message): never
    {
        throw ValidationException::withMessages(['definition.components' => $message]);
    }

    /** @return list<array{template: string, path: string, props: array, children: array}> */
    private function bind(array $nodes, array $data, Authenticatable $operator, string $prefix = ''): array
    {
        $components = [];

        foreach ($nodes as $index => $node) {
            $path = $prefix.$index;
            $components[] = [
                'template' => $this->catalog->component($node['type'])->template,
                'path' => $path,
                'props' => array_map(
                    fn (mixed $value) => is_array($value) ? $this->catalog->resolveBinding($value['bind'], $data, $operator) : $value,
                    $node['props'] ?? [],
                ),
                'children' => $this->bind($node['children'] ?? [], $data, $operator, $path.'.'),
            ];
        }

        return $components;
    }
}
