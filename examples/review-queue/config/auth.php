<?php

use ReviewQueue\Operator;

return [
    'providers' => [
        'users' => ['driver' => 'eloquent', 'model' => Operator::class],
    ],
];
