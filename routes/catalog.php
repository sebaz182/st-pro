<?php

use App\Http\Controllers\Catalog\CatalogOptionsController;
use App\Http\Controllers\Catalog\CommonFaultController;
use App\Http\Controllers\Catalog\DeviceBrandController;
use App\Http\Controllers\Catalog\DeviceModelController;
use App\Http\Controllers\Catalog\DeviceTypeController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Device catalog (Settings > Equipos)
|--------------------------------------------------------------------------
|
| Management: settings.workshop (DeviceCatalogPolicy). The JSON options and
| the on the fly creation are also open to work_orders.create.
|
*/

Route::middleware('auth')->group(function () {
    Route::get('catalog/options', [CatalogOptionsController::class, 'options'])->name('catalog.options');
    Route::post('catalog/brands/quick', [CatalogOptionsController::class, 'quickBrand'])->middleware('throttle:60,1')->name('catalog.brands.quick');
    Route::post('catalog/models/quick', [CatalogOptionsController::class, 'quickModel'])->middleware('throttle:60,1')->name('catalog.models.quick');

    Route::prefix('settings/devices')->name('catalog.')->group(function () {
        Route::redirect('/', '/settings/devices/types');

        Route::get('types', [DeviceTypeController::class, 'index'])->name('types.index');
        Route::post('types', [DeviceTypeController::class, 'store'])->name('types.store');
        Route::put('types/{deviceType}', [DeviceTypeController::class, 'update'])->name('types.update');
        Route::patch('types/{deviceType}/toggle', [DeviceTypeController::class, 'toggle'])->name('types.toggle');
        Route::delete('types/{deviceType}', [DeviceTypeController::class, 'destroy'])->name('types.destroy');

        Route::get('brands', [DeviceBrandController::class, 'index'])->name('brands.index');
        Route::post('brands', [DeviceBrandController::class, 'store'])->name('brands.store');
        Route::put('brands/{deviceBrand}', [DeviceBrandController::class, 'update'])->name('brands.update');
        Route::patch('brands/{deviceBrand}/toggle', [DeviceBrandController::class, 'toggle'])->name('brands.toggle');
        Route::delete('brands/{deviceBrand}', [DeviceBrandController::class, 'destroy'])->name('brands.destroy');

        Route::get('models', [DeviceModelController::class, 'index'])->name('models.index');
        Route::post('models', [DeviceModelController::class, 'store'])->name('models.store');
        Route::put('models/{deviceModel}', [DeviceModelController::class, 'update'])->name('models.update');
        Route::patch('models/{deviceModel}/toggle', [DeviceModelController::class, 'toggle'])->name('models.toggle');
        Route::delete('models/{deviceModel}', [DeviceModelController::class, 'destroy'])->name('models.destroy');

        Route::get('faults', [CommonFaultController::class, 'index'])->name('faults.index');
        Route::post('faults', [CommonFaultController::class, 'store'])->name('faults.store');
        Route::put('faults/{commonFault}', [CommonFaultController::class, 'update'])->name('faults.update');
        Route::patch('faults/{commonFault}/toggle', [CommonFaultController::class, 'toggle'])->name('faults.toggle');
        Route::delete('faults/{commonFault}', [CommonFaultController::class, 'destroy'])->name('faults.destroy');
    });
});
