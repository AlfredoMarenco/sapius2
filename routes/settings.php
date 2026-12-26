<?php

use App\Http\Controllers\Settings\FiscalProfileController;
use App\Http\Controllers\Settings\ProfileController;
use App\Http\Controllers\Settings\SecurityController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth'])->group(function () {
    Route::redirect('settings', '/settings/profile');

    Route::get('settings/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('settings/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::post('settings/profile/request-deletion', [ProfileController::class, 'requestDeletion'])
        ->middleware('throttle:3,60')
        ->name('profile.request-deletion');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::delete('settings/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    Route::get('settings/security', [SecurityController::class, 'edit'])->name('security.edit');

    Route::put('settings/password', [SecurityController::class, 'update'])
        ->middleware('throttle:6,1')
        ->name('user-password.update');

    Route::inertia('settings/appearance', 'settings/appearance')->name('appearance.edit');

    Route::middleware(['invoicing.enabled'])->group(function () {
        Route::get('settings/fiscal', [FiscalProfileController::class, 'edit'])->name('fiscal.edit');
        Route::put('settings/fiscal', [FiscalProfileController::class, 'update'])->name('fiscal.update');
        Route::post('settings/fiscal/parse-constancia', [FiscalProfileController::class, 'parseConstancia'])
            ->middleware('throttle:10,1')
            ->name('fiscal.parse-constancia');
        Route::get('settings/fiscal/constancia', [FiscalProfileController::class, 'downloadConstancia'])->name('fiscal.constancia.download');
    });
});
