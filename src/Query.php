<?php

declare(strict_types=1);

namespace Datashaman\AgenticAdmin;

use Closure;
use Illuminate\Database\Eloquent\Builder;

final readonly class Query
{
    /**
     * @param  array<string, array{label: string, rules: list<mixed>, options?: array<string, string>}>  $filters
     * @param  Closure(Builder, array<string, mixed>): void  $apply
     */
    public function __construct(
        public string $resource,
        public string $label,
        public array $filters,
        public Closure $apply,
    ) {}
}
