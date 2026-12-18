<?php

use App\Http\Controllers\Settings\AppearanceController;
use App\Http\Controllers\Settings\BrandLogoController;
use App\Http\Controllers\Settings\BusinessLogoController;
use App\Http\Controllers\Settings\BusinessProfileController;
use App\Http\Controllers\Settings\ModuleController;
use App\Http\Controllers\Settings\PasswordController;
use App\Http\Controllers\Settings\ProfileController;
use App\Http\Controllers\Settings\WorkshopSettingsController;
use Illuminate\Support\Facades\Route;

// Public on purpose: the login page and the mails show the logo. The file
// name is random and versions the URL.
Route::get('brand/logo/{file}', [BrandLogoController::class, 'show'])
    ->where('file', '[A-Za-z0-9]+\.(png|jpg|svg)')
    ->name('brand.logo');

Route::middleware('auth')->group(function () {
    Route::redirect('settings', 'settings/profile');

    Route::get('settings/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('settings/profile', [ProfileController::class, 'update'])->name('profile.update');

    Route::get('settings/password', [PasswordController::class, 'edit'])->name('password.edit');
    Route::put('settings/password', [PasswordController::class, 'update'])
        ->middleware('throttle:password')
        ->name('password.update');

    // Theme of each user (own preference: no permission).
    Route::get('settings/appearance', [AppearanceController::class, 'edit'])->name('appearance');
    Route::put('settings/appearance', [AppearanceController::class, 'update'])->name('appearance.update');

    // Business data, logo, colors and themes (settings.business).
    Route::get('settings/business', [BusinessProfileController::class, 'edit'])->name('business.edit');
    Route::put('settings/business', [BusinessProfileController::class, 'update'])->name('business.update');
    Route::post('settings/business/theme-preview', [BusinessProfileController::class, 'previewTheme'])->middleware('throttle:60,1')->name('business.theme-preview');
    Route::post('settings/business/logo', [BusinessLogoController::class, 'store'])->middleware('throttle:10,1')->name('business.logo.store');
    Route::delete('settings/business/logo', [BusinessLogoController::class, 'destroy'])->name('business.logo.destroy');

    // Workshop parameters (settings.workshop).
    Route::get('settings/workshop', [WorkshopSettingsController::class, 'edit'])->name('workshop-settings.edit');
    Route::put('settings/workshop', [WorkshopSettingsController::class, 'update'])->name('workshop-settings.update');

    // Modules on and off (settings.modules).
    Route::get('settings/modules', [ModuleController::class, 'index'])->name('modules.index');
    Route::put('settings/modules/{module}', [ModuleController::class, 'update'])->name('modules.update');
});
