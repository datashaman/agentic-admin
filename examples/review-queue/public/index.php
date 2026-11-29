<?php

declare(strict_types=1);

use Illuminate\Http\Request;

$autoload = __DIR__.'/../vendor/autoload.php';
require is_file($autoload) ? $autoload : __DIR__.'/../../../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';

$app->handleRequest(Request::capture());
