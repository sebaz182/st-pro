<?php

namespace App\Actions\WorkOrders;

use App\Actions\Documents\StoreDocument;
use App\Enums\DocumentKind;
use App\Models\Document;
use App\Models\User;
use App\Models\WorkOrder;
use App\Support\AppUrl;
use App\Support\LogoDataUri;
use App\Support\PdfRenderer;
use App\Support\QrCode;

/**
 * Renders the intake receipt (A4, two copies) and stores it as a new,
 * immutable document: file in the private disk (never overwritten) plus its
 * row with the SHA-256 and the snapshot. If anything fails after the file was
 * written, the file is removed. Inside CreateWorkOrder it runs in the same
 * transaction: a failure rolls back the work order and its number.
 *
 * The pickup code and the QR addresses are read from the work order when it
 * renders: they go to the PDF, not to the snapshot.
 */
class GenerateIntakeReceipt
{
    public const DISK = StoreDocument::DISK;

    public function __construct(
        private readonly BuildIntakeReceiptSnapshot $buildSnapshot,
        private readonly StoreDocument $store,
    ) {}

    public function handle(User $actor, WorkOrder $order): Document
    {
        $snapshot = $this->buildSnapshot->handle($order);
        $pdf = PdfRenderer::render('documents.intake-receipt', $this->viewData($order, $snapshot));

        return $this->store->handle($order, DocumentKind::IntakeReceipt, 'work-orders/'.$order->id, $pdf, $snapshot, $actor);
    }

    /**
     * Data of the view: the snapshot plus what never goes into it (pickup
     * code, QR addresses) and the logo as a data URI.
     *
     * @param  array<string, mixed>  $snapshot
     * @return array<string, mixed>
     */
    public function viewData(WorkOrder $order, array $snapshot): array
    {
        return [
            ...$snapshot,
            'logo' => LogoDataUri::for($snapshot['business']['logo_path'] ?? null),
            // Client's copy only.
            'pickup_code' => $order->pickup_code,
            'public_qr' => $order->public_token !== null ? QrCode::png(AppUrl::route('public-status.show', ['token' => $order->public_token])) : null,
            'internal_qr' => QrCode::png(AppUrl::route('work-orders.short', ['number' => $order->number])),
        ];
    }
}
