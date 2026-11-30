<?php

declare(strict_types=1);

namespace Datashaman\AgenticAdmin;

use Closure;
use DateTimeInterface;
use Illuminate\Contracts\Auth\Authenticatable;

final readonly class Binding
{
    public const SHAPES = ['records', 'record', 'metrics', 'series', 'events'];

    /**
     * @param  Closure(array, Authenticatable): mixed  $resolve
     * @param  list<string>  $dependsOn  Built-in data sources this Binding uses
     */
    public function __construct(
        public string $shape,
        public string $description,
        public Closure $resolve,
        public array $dependsOn,
        public string $label = 'Data',
    ) {}

    public function accepts(mixed $value, array $rows): bool
    {
        if ($this->shape === 'record') {
            return $value === null || in_array($value, $rows, true);
        }

        if (!is_array($value) || !array_is_list($value)) {
            return false;
        }

        foreach ($value as $item) {
            if (!is_array($item) || !$this->acceptsItem($item, $rows)) {
                return false;
            }
        }

        return true;
    }

    private function acceptsItem(array $item, array $rows): bool
    {
        $value = $item['value'] ?? null;
        $number = is_int($value) || (is_float($value) && is_finite($value));
        $tone = !array_key_exists('tone', $item) || in_array($item['tone'], Component::TONES, true);

        return match ($this->shape) {
            'records' => in_array($item, $rows, true),
            'metrics' => is_string($item['label'] ?? null) && ($number || is_string($value)) && $tone,
            'series' => is_string($item['label'] ?? null) && $number,
            'events' => (is_string($item['at'] ?? null) || ($item['at'] ?? null) instanceof DateTimeInterface)
                && is_string($item['title'] ?? null) && $tone
                && (!array_key_exists('detail', $item) || is_string($item['detail'])),
            default => false,
        };
    }
}
