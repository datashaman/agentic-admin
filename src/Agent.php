<?php

declare(strict_types=1);

namespace Datashaman\AgenticAdmin;

interface Agent
{
    /**
     * @param  array<string, mixed>  $catalog
     * @return array<string, mixed>
     */
    public function compose(string $task, array $catalog): array;
}
