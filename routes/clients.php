<?php

use App\Http\Controllers\Clients\ClientController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Clients module (core, always on)
|--------------------------------------------------------------------------
|
| Authorization is done by ClientPolicy (controller and Form Requests).
|
*/

Route::middleware('auth')->group(function () {
    Route::post('clients/quick', [ClientController::class, 'quickStore'])->name('clients.quick-store');
    Route::get('clients/{client}/history', [ClientController::class, 'history'])->name('clients.history');
    Route::resource('clients', ClientController::class);
});
