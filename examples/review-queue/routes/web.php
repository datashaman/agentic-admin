<?php

declare(strict_types=1);

use Datashaman\AgenticAdmin\AdminRoutes;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;

AdminRoutes::register();

Route::redirect('/', '/agentic-admin');

Route::get('/login', function (): View {
    abort_unless(app()->environment('local', 'testing'), 404);

    return view('login');
})->name('login');

Route::post('/login', function (Request $request): RedirectResponse {
    abort_unless(app()->environment('local', 'testing'), 404);

    $credentials = $request->validate(['email' => 'required|email', 'password' => 'required|string']);

    if (!Auth::attempt($credentials)) {
        throw ValidationException::withMessages(['email' => 'The email or password is incorrect.']);
    }

    $request->session()->regenerate();

    return redirect()->intended(route('agentic-admin.index'));
});
