<?php

use App\Http\Controllers\RentalOverrideController;
use App\Http\Middleware\ActiveAccount;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', ActiveAccount::class])
    ->prefix('tenants/{tenant}/assignments/{assignment}/rental-overrides')
    ->name('rental-overrides.')
    ->group(function () {
        Route::get('/', [RentalOverrideController::class, 'index'])->name('index')->withTrashed();
        Route::get('create', [RentalOverrideController::class, 'create'])->name('create')->withTrashed();
        Route::post('/', [RentalOverrideController::class, 'store'])->name('store')->withTrashed();
        Route::post('preview', [RentalOverrideController::class, 'preview'])->name('preview')->withTrashed();
        Route::get('{override}/edit', [RentalOverrideController::class, 'edit'])->name('edit')->withTrashed();
        Route::put('{override}', [RentalOverrideController::class, 'update'])->name('update')->withTrashed();
        Route::post('{override}/submit', [RentalOverrideController::class, 'submit'])->name('submit')->withTrashed();
        Route::post('{override}/approve', [RentalOverrideController::class, 'approve'])->name('approve')->withTrashed();
        Route::post('{override}/reject', [RentalOverrideController::class, 'reject'])->name('reject')->withTrashed();
        Route::post('{override}/revoke', [RentalOverrideController::class, 'revoke'])->name('revoke')->withTrashed();
    });
