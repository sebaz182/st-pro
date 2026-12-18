<?php

use App\Http\Controllers\DashboardController;
use Illuminate\Support\Facades\Route;

// No public landing page: guests go to the login (via the "auth" middleware).
Route::redirect('/', '/dashboard')->name('home');

Route::get('dashboard', DashboardController::class)->middleware('auth')->name('dashboard');

require __DIR__.'/settings.php';
require __DIR__.'/security.php';
require __DIR__.'/clients.php';
require __DIR__.'/devices.php';
require __DIR__.'/work_orders.php';
require __DIR__.'/catalog.php';
require __DIR__.'/auth.php';
