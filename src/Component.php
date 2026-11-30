<?php

declare(strict_types=1);

namespace Datashaman\AgenticAdmin;

final readonly class Component
{
    public const TONES = ['neutral', 'info', 'success', 'warning', 'danger'];

    public array $inputs;

    /**
     * @param  array<string, array{description?: string, type?: string, accepts?: string, required?: bool, options?: list<string>, min?: int, max?: int}>  $inputs
     * @param  list<string>  $interactions
     */
    public function __construct(
        public string $template,
        array $inputs = [],
        public bool $acceptsChildren = false,
        public array $interactions = [],
        public ?string $action = null,
        public int $maxChildren = ViewGrammar::MAX_CHILDREN,
    ) {
        foreach ($inputs as $name => &$input) {
            $input['description'] ??= ucfirst(str_replace(['-', '_'], ' ', $name)).'.';
        }

        $this->inputs = $inputs;
    }
}
