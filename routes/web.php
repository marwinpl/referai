<?php

use App\Http\Controllers\AnalysisController;
use App\Http\Controllers\Auth\GoogleAuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\MatchFolderController;
use Illuminate\Support\Facades\Route;

Route::inertia('/privacy', 'legal/privacy')->name('privacy');
Route::inertia('/terms', 'legal/terms')->name('terms');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', [DashboardController::class, 'index'])->name('dashboard');

    Route::get('analyses', [AnalysisController::class, 'index'])->name('analyses.index');
    Route::get('analyses/create', [AnalysisController::class, 'create'])->name('analyses.create');
    Route::post('analyses', [AnalysisController::class, 'store'])->middleware('throttle:analyses-upload')->name('analyses.store');
    Route::get('analyses/{analysis}', [AnalysisController::class, 'show'])->name('analyses.show');
    Route::get('analyses/{analysis}/status', [AnalysisController::class, 'status'])->name('analyses.status');
    Route::get('analyses/{analysis}/clip', [AnalysisController::class, 'clip'])->name('analyses.clip');
    Route::post('analyses/{analysis}/retry', [AnalysisController::class, 'retry'])->middleware('throttle:analyses-upload')->name('analyses.retry');

    Route::patch('match-folders/{matchFolder}', [MatchFolderController::class, 'update'])->name('match-folders.update');
    Route::delete('match-folders/{matchFolder}', [MatchFolderController::class, 'destroy'])->name('match-folders.destroy');
});

Route::middleware('guest')->group(function () {
    Route::inertia('/', 'welcome')->name('home');

    Route::get('auth/google/redirect', [GoogleAuthController::class, 'redirect'])->name('auth.google.redirect');
    Route::get('auth/google/callback', [GoogleAuthController::class, 'callback'])->name('auth.google.callback');
});

require __DIR__.'/settings.php';

// Scoped to local/testing so the fake Gemini endpoint's route never exists in
// production's route table at all — the config-gated abort_unless() inside
// dusk.php is the per-request toggle within these environments, not the only
// protection against it being reachable.
if (app()->environment('local', 'testing')) {
    require __DIR__.'/dusk.php';
}
