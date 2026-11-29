<?php

declare(strict_types=1);

namespace Datashaman\AgenticAdmin;

use Closure;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final readonly class Action
{
    /**
     * @param  array<string, list<mixed>>  $rules  Validation rules keyed by argument name
     * @param  Closure(Authenticatable, Model, array): bool  $authorize
     * @param  Closure(Authenticatable, Model, array): string  $handle  Returns a message for the Operator
     * @param  bool|Closure(Authenticatable, Model, array): bool  $requiresConfirmation
     * @param  (Closure(Authenticatable, Model, array): bool)|null  $authorizeConfirmation
     */
    public function __construct(
        public string $resource,
        public string $label,
        public array $rules,
        public Closure $authorize,
        public Closure $handle,
        public bool|Closure $requiresConfirmation = true,
        public ?Closure $authorizeConfirmation = null,
    ) {}

    public function validateArguments(mixed $arguments): array
    {
        if (!is_array($arguments) || array_diff_key($arguments, $this->rules) !== []) {
            throw ValidationException::withMessages(['arguments' => 'Use the arguments defined for this Action.']);
        }

        return Validator::validate($arguments, $this->rules);
    }

    public function needsConfirmation(Authenticatable $operator, Model $target, array $arguments): bool
    {
        return $this->requiresConfirmation instanceof Closure
            ? ($this->requiresConfirmation)($operator, $target, $arguments)
            : $this->requiresConfirmation;
    }

    public function authorizeConfirmer(Authenticatable $operator, Model $target, array $arguments): void
    {
        abort_if($this->authorizeConfirmation !== null && !($this->authorizeConfirmation)($operator, $target, $arguments), 403);
    }
}
