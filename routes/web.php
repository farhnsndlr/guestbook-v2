<?php

use App\Http\Controllers\AppointmentController;
use App\Http\Controllers\PositionController;
use App\Http\Controllers\ServiceController;
use App\Http\Controllers\StaffController;
use App\Http\Controllers\TeamController;
use App\Http\Controllers\VisitorController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::inertia('dashboard', 'dashboard')->name('dashboard');

    Route::resource('teams', TeamController::class);
    Route::resource('positions', PositionController::class);
    Route::resource('services', ServiceController::class);
    Route::resource('staff', StaffController::class);
    Route::resource('visitors', VisitorController::class);
    Route::resource('appointments', AppointmentController::class);

    Route::prefix('staff/{staff}')->name('staff.')->group(function () {
        Route::post('services', [StaffController::class, 'assignService'])->name('services.assign');
        Route::delete('services/{service}', [StaffController::class, 'removeService'])->name('services.remove');
    });
});

require __DIR__.'/settings.php';
