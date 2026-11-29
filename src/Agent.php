<?php

declare(strict_types=1);

namespace Datashaman\AgenticAdmin;

interface Agent
{
    /**
     * @param  array<string, mixed>  $catalog
     * @return array<string, mixed> A View definition or a missing_capability outcome with a disclosed gap key.
     */
    public function compose(string $task, array $catalog): array;
}
