<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'welcome')->name('home');

// TEMPORARY (Faza 2 verification, remove after use): FrankenPHP thread
// saturation check. Gated by DIAG_TOKEN env var (unset in prod by default,
// so the route 404s unless explicitly enabled for the test window).
// See context/changes/deployment/deployment-plan.md, Faza 2.
if ($token = config('app.diag_token')) {
    Route::get('/__diag/sleep30', function (Request $request) use ($token) {
        abort_unless(hash_equals($token, (string) $request->query('token')), 404);
        sleep(30);

        return response()->json(['slept' => 30, 'pid' => getmypid()]);
    });
}

Route::middleware(['auth', 'verified'])->group(function () {
    Route::inertia('dashboard', 'dashboard')->name('dashboard');
});

require __DIR__.'/settings.php';
