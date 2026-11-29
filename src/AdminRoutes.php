<?php

declare(strict_types=1);

namespace Datashaman\AgenticAdmin;

use Illuminate\Support\Facades\Route;

final class AdminRoutes
{
    public static function register(): void
    {
        Route::prefix('agentic-admin')->name('agentic-admin.')->middleware(['web', 'auth'])->group(function (): void {
            Route::get('/', [AdminController::class, 'index'])->name('index');
            Route::post('/', [AdminController::class, 'submit'])->name('submit');
            Route::post('/saved-views', [AdminController::class, 'saveView'])->name('saved-views.save');
            Route::post('/actions', [ActionController::class, 'requestAction'])->name('actions.request');
            Route::post('/actions/{invocation}/confirm', [ActionController::class, 'confirm'])
                ->whereUuid('invocation')->middleware('signed')->name('actions.confirm');
            Route::get('/catalog', [AdminController::class, 'catalog'])->name('catalog');
            Route::get('/capability-proposals', [AdminController::class, 'proposals'])
                ->middleware('can:review-capability-proposals')->name('capability-proposals');
        });
    }
}
