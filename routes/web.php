<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\PwaController;
use Illuminate\Support\Facades\Route;

// No public landing page: guests go to the login (via the "auth" middleware).
Route::redirect('/', '/dashboard')->name('home');

Route::get('dashboard', DashboardController::class)->middleware('auth')->name('dashboard');

// PWA: public because the browser asks for them without cookies.
Route::get('manifest.webmanifest', [PwaController::class, 'manifest'])->name('pwa.manifest');
Route::get('pwa/icon-{size}.png', [PwaController::class, 'icon'])->whereIn('size', ['192', '512'])->name('pwa.icon');

require __DIR__.'/settings.php';
require __DIR__.'/security.php';
require __DIR__.'/clients.php';
require __DIR__.'/devices.php';
require __DIR__.'/work_orders.php';
require __DIR__.'/catalog.php';
require __DIR__.'/auth.php';
