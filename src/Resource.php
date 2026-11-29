<?php

declare(strict_types=1);

namespace Datashaman\AgenticAdmin;

use Closure;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

final readonly class Resource
{
    /**
     * @param  class-string<Model>  $model
     * @param  array<string, string>  $fields  Field names and display labels
     * @param  list<string>  $sortable  Columns safe to sort for any Operator who can see the record
     * @param  Closure(Builder, Authenticatable): void  $scope
     * @param  Closure(Model, Authenticatable): list<string>  $visibleFields
     */
    public function __construct(
        public string $model,
        public array $fields,
        public array $sortable,
        public Closure $scope,
        public Closure $visibleFields,
    ) {}

    /** @return array<string, string> */
    public function sortOptions(): array
    {
        return array_intersect_key($this->fields, array_fill_keys($this->sortable, true));
    }

    public function visibleTo(Authenticatable $operator): Builder
    {
        $records = $this->model::query();
        ($this->scope)($records, $operator);

        return $records;
    }

    /** @return array{key: string, fields: array<string, scalar|null>} */
    public function project(Model $record, Authenticatable $operator): array
    {
        $fields = [];

        foreach (($this->visibleFields)($record, $operator) as $field) {
            if (!isset($this->fields[$field])) {
                continue;
            }

            $value = $record->getAttribute($field);

            if (is_scalar($value) || $value === null) {
                $fields[$field] = $value;
            }
        }

        return ['key' => (string) $record->getKey(), 'fields' => $fields];
    }
}
