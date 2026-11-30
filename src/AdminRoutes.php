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
            Route::get('/saved-views', [AdminController::class, 'savedViews'])->name('saved-views.index');
            Route::post('/saved-views/current', [AdminController::class, 'saveCurrentView'])->name('saved-views.current');
            Route::get('/saved-views/{savedView}/open', [AdminController::class, 'openSavedView'])
                ->whereUuid('savedView')->name('saved-views.open');
            Route::post('/saved-views/{savedView}/share', [SavedViewSharingController::class, 'share'])
                ->whereUuid('savedView')->name('saved-views.share');
            Route::get('/saved-views/{savedView}', [SavedViewSharingController::class, 'open'])
                ->whereUuid('savedView')->middleware('signed')->name('saved-views.shared');
            Route::post('/actions', [ActionController::class, 'requestAction'])->name('actions.request');
            Route::post('/actions/{invocation}/confirm', [ActionController::class, 'confirm'])
                ->whereUuid('invocation')->middleware('signed')->name('actions.confirm');
            Route::get('/catalog', [AdminController::class, 'catalog'])->name('catalog');
            Route::post('/view-notes', [ViewNoteController::class, 'store'])->name('view-notes.store');
            Route::get('/view-notes', [ViewNoteController::class, 'index'])->name('view-notes.index');
            Route::middleware('can:review-capability-proposals')->group(function (): void {
                Route::get('/capability-proposals', [AdminController::class, 'proposals'])->name('capability-proposals');
                Route::post('/capability-proposals/{proposal}/dismiss', [AdminController::class, 'dismissProposal'])
                    ->whereNumber('proposal')->name('capability-proposals.dismiss');
            });
        });
    }
}
