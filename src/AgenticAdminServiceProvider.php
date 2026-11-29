<?php

declare(strict_types=1);

namespace Datashaman\AgenticAdmin;

use Illuminate\Support\ServiceProvider;

final class AgenticAdminServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(Catalog::class);
        $this->app->singleton(CapabilityProposals::class);
        $this->app->singleton(SavedViews::class);
    }

    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'agentic-admin');
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
    }
}
