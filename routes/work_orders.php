<?php

use App\Http\Controllers\WorkOrders\PublicQuoteDecisionController;
use App\Http\Controllers\WorkOrders\PublicStatusController;
use App\Http\Controllers\WorkOrders\WorkOrderAssignmentController;
use App\Http\Controllers\WorkOrders\WorkOrderController;
use App\Http\Controllers\WorkOrders\WorkOrderDiagnosisController;
use App\Http\Controllers\WorkOrders\WorkOrderDocumentController;
use App\Http\Controllers\WorkOrders\WorkOrderHistoryController;
use App\Http\Controllers\WorkOrders\WorkOrderLookupController;
use App\Http\Controllers\WorkOrders\WorkOrderNoteController;
use App\Http\Controllers\WorkOrders\WorkOrderPasswordController;
use App\Http\Controllers\WorkOrders\WorkOrderPrintController;
use App\Http\Controllers\WorkOrders\WorkOrderPublicLinkController;
use App\Http\Controllers\WorkOrders\WorkOrderQuoteActionController;
use App\Http\Controllers\WorkOrders\WorkOrderQuoteController;
use App\Http\Controllers\WorkOrders\WorkOrderQuoteDocumentController;
use App\Http\Controllers\WorkOrders\WorkOrderShortLinkController;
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

    // Target of the internal QR: permission first (403 whether it exists or not), then 404.
    Route::get('ot/{number}', WorkOrderShortLinkController::class)->whereNumber('number')->name('work-orders.short');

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

        Route::get('documents/{document}', [WorkOrderDocumentController::class, 'show'])
            ->whereNumber('document')->middleware('throttle:work-order-documents')->name('work-orders.documents.show');
        Route::post('intake-receipt/regenerate', [WorkOrderDocumentController::class, 'regenerate'])
            ->middleware('throttle:work-order-regenerate')->name('work-orders.intake-receipt.regenerate');
        Route::get('label', [WorkOrderPrintController::class, 'label'])
            ->middleware('throttle:work-order-documents')->name('work-orders.label');
        Route::post('public-link/regenerate', [WorkOrderPublicLinkController::class, 'regenerate'])
            ->middleware('throttle:work-order-regenerate')->name('work-orders.public-link.regenerate');

        Route::post('notes', [WorkOrderNoteController::class, 'store'])->name('work-orders.notes.store');
        Route::put('notes/{note}', [WorkOrderNoteController::class, 'update'])->name('work-orders.notes.update');
        Route::delete('notes/{note}', [WorkOrderNoteController::class, 'destroy'])->name('work-orders.notes.destroy');

        // Quotes (Step 5). {quote} is resolved from $workOrder->quotes(): another work order's quote is a 404.
        Route::post('quotes', [WorkOrderQuoteController::class, 'store'])->name('work-orders.quotes.store');
        Route::whereNumber('quote')->prefix('quotes/{quote}')->group(function () {
            Route::get('/', [WorkOrderQuoteController::class, 'show'])->name('work-orders.quotes.show');
            Route::get('edit', [WorkOrderQuoteController::class, 'edit'])->name('work-orders.quotes.edit');
            Route::put('/', [WorkOrderQuoteController::class, 'update'])->name('work-orders.quotes.update');
            Route::delete('/', [WorkOrderQuoteController::class, 'destroy'])->name('work-orders.quotes.destroy');
            Route::get('preview', [WorkOrderQuoteDocumentController::class, 'preview'])
                ->middleware('throttle:work-order-documents')->name('work-orders.quotes.preview');
            Route::get('pdf', [WorkOrderQuoteDocumentController::class, 'pdf'])
                ->middleware('throttle:work-order-documents')->name('work-orders.quotes.pdf');
            Route::post('send', [WorkOrderQuoteActionController::class, 'send'])->name('work-orders.quotes.send');
            Route::post('revise', [WorkOrderQuoteActionController::class, 'revise'])->name('work-orders.quotes.revise');
            Route::post('accept', [WorkOrderQuoteActionController::class, 'accept'])->name('work-orders.quotes.accept');
            Route::post('reject', [WorkOrderQuoteActionController::class, 'reject'])->name('work-orders.quotes.reject');
        });
    });
});

// Public on purpose (the QR of the client's copy). The token is validated in
// the controller so every failure is the same 404; throttled per IP.
Route::get('r/{token}', [PublicStatusController::class, 'show'])
    ->middleware('throttle:public-status')->name('public-status.show');

// The client's answer to a quote from the public link: POST only (a GET never
// decides, link previewers open them), with CSRF (web group) and a double throttle.
Route::whereNumber('number')->prefix('r/{token}/quote/{number}')->middleware('throttle:public-quote-decision')->group(function () {
    Route::post('accept', [PublicQuoteDecisionController::class, 'accept'])->name('public-quote.accept');
    Route::post('reject', [PublicQuoteDecisionController::class, 'reject'])->name('public-quote.reject');
});
