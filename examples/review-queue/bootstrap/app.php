<?php

declare(strict_types=1);

use Datashaman\AgenticAdmin\AgenticAdminServiceProvider;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Application;
use Laravel\Ai\AiServiceProvider;
use ReviewQueue\ReviewQueueServiceProvider;

$files = new Filesystem();

foreach (['bootstrap/cache', 'storage/framework/sessions', 'storage/framework/views'] as $directory) {
    $files->ensureDirectoryExists(dirname(__DIR__).'/'.$directory);
}

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(web: __DIR__.'/../routes/web.php')
    ->withProviders([AgenticAdminServiceProvider::class, AiServiceProvider::class, ReviewQueueServiceProvider::class])
    ->withMiddleware()
    ->withExceptions()
    ->create();
