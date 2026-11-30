<?php

declare(strict_types=1);

namespace Datashaman\AgenticAdmin;

use Closure;
use DateTimeInterface;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

final readonly class Resource
{
    private const FORMATS = ['text', 'enum', 'number', 'percent', 'datetime', 'boolean'];

    /** @var array<string, string> */
    public array $fields;

    /** @var array<string, array{label: string, format: string, labels?: array}> */
    private array $definitions;

    /**
     * @param  class-string<Model>  $model
     * @param  array<string, string|array{label: string, format?: string, labels?: array}>  $fields
     * @param  list<string>  $sortable  Columns safe to sort for any Operator who can see the record
     * @param  Closure(Builder, Authenticatable): void  $scope
     * @param  Closure(Model, Authenticatable): list<string>  $visibleFields
     * @param  (Closure(Model): ?string)|null  $link
     */
    public function __construct(
        public string $model,
        array $fields,
        public array $sortable,
        public Closure $scope,
        public Closure $visibleFields,
        public ?Closure $link = null,
    ) {
        $definitions = [];
        foreach ($fields as $name => $field) {
            $definition = (is_string($field) ? ['label' => $field] : $field) + ['format' => 'text'];
            if (!is_string($definition['label'] ?? null) || !in_array($definition['format'], self::FORMATS, true)) {
                throw new InvalidArgumentException("Provide a label and supported format for the {$name} Resource field.");
            }

            $definitions[$name] = $definition;
        }

        $this->definitions = $definitions;
        $this->fields = array_map(static fn (array $field): string => $field['label'], $this->definitions);
    }

    public function describeFields(): array
    {
        return array_map(static fn (array $field): array => [
            'label' => $field['label'],
            'format' => $field['format'],
        ], $this->definitions);
    }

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

    /** @return array{key: string, fields: array<string, scalar|null>, display: array<string, string>, url?: string} */
    public function project(Model $record, Authenticatable $operator): array
    {
        $fields = [];
        $display = [];

        foreach (($this->visibleFields)($record, $operator) as $field) {
            if (!isset($this->fields[$field])) {
                continue;
            }

            $value = $record->getAttribute($field);
            $format = $this->definitions[$field]['format'];
            if (($format === 'datetime' || $format === 'text') && $value instanceof DateTimeInterface) {
                $fields[$field] = $value->format(DateTimeInterface::ATOM);
                $display[$field] = $value->format('Y-m-d H:i T');
            } elseif (is_scalar($value) || $value === null) {
                $fields[$field] = $value;
                $display[$field] = $this->formatScalar($field, $value);
            }
        }

        $row = ['key' => (string) $record->getKey(), 'fields' => $fields, 'display' => $display];
        $url = $this->link === null ? null : ($this->link)($record);

        if (is_string($url) && preg_match('~\A(?:https?://[^/]|/(?!/))~i', $url) === 1
            && !str_contains($url, chr(92)) && preg_match('/[\x00-\x20\x7f]/', $url) === 0) {
            $row['url'] = $url;
        }

        return $row;
    }

    private function formatScalar(string $field, string|int|float|bool|null $value): string
    {
        if ($value === null) {
            return '—';
        }

        $definition = $this->definitions[$field];
        $number = is_numeric($value) && is_finite((float) $value);

        return match ($definition['format']) {
            'enum' => $definition['labels'][(string) $value] ?? (string) $value,
            'number' => $number ? $this->number((float) $value) : (string) $value,
            'percent' => $number && is_finite((float) $value * 100) ? $this->number((float) $value * 100).'%' : (string) $value,
            'boolean' => match (filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE)) {
                true => 'Yes',
                false => 'No',
                null => (string) $value,
            },
            default => (string) $value,
        };
    }

    private function number(float $value): string
    {
        return rtrim(rtrim(number_format($value, 2), '0'), '.');
    }
}
