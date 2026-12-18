<?php

use App\Http\Controllers\WorkOrders\WorkOrderAssignmentController;
use App\Http\Controllers\WorkOrders\WorkOrderController;
use App\Http\Controllers\WorkOrders\WorkOrderDiagnosisController;
use App\Http\Controllers\WorkOrders\WorkOrderHistoryController;
use App\Http\Controllers\WorkOrders\WorkOrderLookupController;
use App\Http\Controllers\WorkOrders\WorkOrderNoteController;
use App\Http\Controllers\WorkOrders\WorkOrderPasswordController;
use App\Http\Controllers\WorkOrders\WorkOrderStatusController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Work orders (core, always on)
|--------------------------------------------------------------------------
|
| Authorization is done by WorkOrderPolicy / WorkOrderNotePolicy (permissions
| work_orders.*). The route key is the visible number. There is no delete
| route: a work order with an error is cancelled. The documents, the label,
| the public link, /ot/{number} and the PWA arrive in Step 4.3.
|
*/

Route::middleware('auth')->group(function () {
    Route::get('work-orders/lookup/clients', [WorkOrderLookupController::class, 'clients'])
        ->middleware('throttle:60,1')->name('work-orders.lookup.clients');
    Route::get('work-orders/lookup/devices', [WorkOrderLookupController::class, 'devices'])
        ->middleware('throttle:60,1')->name('work-orders.lookup.devices');

    Route::get('work-orders', [WorkOrderController::class, 'index'])->name('work-orders.index');
    Route::get('work-orders/create', [WorkOrderController::class, 'create'])->name('work-orders.create');
    Route::post('work-orders', [WorkOrderController::class, 'store'])->name('work-orders.store');

    Route::scopeBindings()->whereNumber('workOrder')->prefix('work-orders/{workOrder}')->group(function () {
        Route::get('/', [WorkOrderController::class, 'show'])->name('work-orders.show');
        Route::get('edit', [WorkOrderController::class, 'edit'])->name('work-orders.edit');
        Route::put('/', [WorkOrderController::class, 'update'])->name('work-orders.update');
        Route::get('history', WorkOrderHistoryController::class)->name('work-orders.history');

        Route::post('assign', [WorkOrderAssignmentController::class, 'store'])->name('work-orders.assign');
        Route::post('start-diagnosis', [WorkOrderStatusController::class, 'startDiagnosis'])->name('work-orders.start-diagnosis');
        Route::put('diagnosis', [WorkOrderDiagnosisController::class, 'diagnosis'])->name('work-orders.diagnosis');
        Route::put('estimated-delivery', [WorkOrderDiagnosisController::class, 'estimatedDelivery'])->name('work-orders.estimated-delivery');
        Route::post('pause', [WorkOrderStatusController::class, 'pause'])->name('work-orders.pause');
        Route::post('resume', [WorkOrderStatusController::class, 'resume'])->name('work-orders.resume');
        Route::post('ready', [WorkOrderStatusController::class, 'ready'])->name('work-orders.ready');
        Route::post('withdraw', [WorkOrderStatusController::class, 'withdraw'])->name('work-orders.withdraw');
        Route::post('cancel', [WorkOrderStatusController::class, 'cancel'])->name('work-orders.cancel');

        Route::post('password/reveal', [WorkOrderPasswordController::class, 'reveal'])
            ->middleware('throttle:10,1')->name('work-orders.password.reveal');

        Route::post('notes', [WorkOrderNoteController::class, 'store'])->name('work-orders.notes.store');
        Route::put('notes/{note}', [WorkOrderNoteController::class, 'update'])->name('work-orders.notes.update');
        Route::delete('notes/{note}', [WorkOrderNoteController::class, 'destroy'])->name('work-orders.notes.destroy');
    });
});
