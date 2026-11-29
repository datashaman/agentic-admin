<?php

declare(strict_types=1);

namespace Datashaman\AgenticAdmin;

interface Agent
{
    /**
     * @param  array<string, mixed>  $catalog
     * @return array<string, mixed> A View definition, a missing_capability gap key, or an unsupported_task explanation with an optional alternative_query.
     */
    public function compose(string $task, array $catalog): array;
}
