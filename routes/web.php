<?php

use App\Http\Controllers\PositionController;
use App\Http\Controllers\ServiceController;
use App\Http\Controllers\TeamController;
use App\Http\Controllers\WorkUnitController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::inertia('dashboard', 'dashboard')->name('dashboard');

    Route::resource('work-units', WorkUnitController::class);
    Route::resource('teams', TeamController::class);
    Route::resource('positions', PositionController::class);
    Route::resource('services', ServiceController::class);
});

require __DIR__.'/settings.php';
