<?php

use App\Http\Controllers\Devices\DeviceController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Devices of the clients (core, always on)
|--------------------------------------------------------------------------
|
| Authorization is done by DevicePolicy (work_orders.view / create / update).
| No destroy route: a device with history is never deleted.
|
*/

Route::middleware('auth')->group(function () {
    Route::get('clients/{client}/devices/create', [DeviceController::class, 'create'])->name('clients.devices.create');
    Route::post('clients/{client}/devices', [DeviceController::class, 'store'])->name('clients.devices.store');

    Route::get('devices', [DeviceController::class, 'index'])->name('devices.index');
    Route::get('devices/{device}', [DeviceController::class, 'show'])->name('devices.show');
    Route::get('devices/{device}/edit', [DeviceController::class, 'edit'])->name('devices.edit');
    Route::put('devices/{device}', [DeviceController::class, 'update'])->name('devices.update');
});
