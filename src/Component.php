<?php

declare(strict_types=1);

namespace Datashaman\AgenticAdmin;

final readonly class Component
{
    /**
     * @param  array<string, array{type: string, required?: bool, binding?: string}>  $inputs
     * @param  list<string>  $interactions
     */
    public function __construct(
        public string $template,
        public array $inputs = [],
        public bool $acceptsChildren = false,
        public array $interactions = [],
        public ?string $action = null,
    ) {}
}
