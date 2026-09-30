<?php

use App\Http\Controllers\AnalysisController;
use App\Http\Controllers\Auth\GoogleAuthController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'welcome')->name('home');

Route::inertia('/privacy', 'legal/privacy')->name('privacy');
Route::inertia('/terms', 'legal/terms')->name('terms');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::inertia('dashboard', 'dashboard')->name('dashboard');

    Route::get('analyses/create', [AnalysisController::class, 'create'])->name('analyses.create');
    Route::post('analyses', [AnalysisController::class, 'store'])->middleware('throttle:analyses-upload')->name('analyses.store');
    Route::get('analyses/{analysis}', [AnalysisController::class, 'show'])->name('analyses.show');
    Route::get('analyses/{analysis}/status', [AnalysisController::class, 'status'])->name('analyses.status');
    Route::get('analyses/{analysis}/clip', [AnalysisController::class, 'clip'])->name('analyses.clip');
    Route::post('analyses/{analysis}/retry', [AnalysisController::class, 'retry'])->middleware('throttle:analyses-upload')->name('analyses.retry');
});

Route::middleware('guest')->group(function () {
    Route::get('auth/google/redirect', [GoogleAuthController::class, 'redirect'])->name('auth.google.redirect');
    Route::get('auth/google/callback', [GoogleAuthController::class, 'callback'])->name('auth.google.callback');
});

require __DIR__.'/settings.php';
require __DIR__.'/dusk.php';
