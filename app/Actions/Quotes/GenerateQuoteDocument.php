<?php

namespace App\Actions\Quotes;

use App\Actions\Documents\StoreDocument;
use App\Enums\DocumentKind;
use App\Models\Document;
use App\Models\Quote;
use App\Models\User;
use App\Support\AppUrl;
use App\Support\LogoDataUri;
use App\Support\PdfRenderer;
use App\Support\QrCode;

/**
 * Renders the A4 PDF of a sent quote and stores it as an immutable document
 * (docs/modulos/presupuestos.md 10). Generated once, when the quote is sent:
 * there is no "regenerate" because the quote cannot change. It runs inside the
 * transaction of SendQuote: if it fails, everything goes back, number included.
 * The QR address is read from the work order when it renders (not in the snapshot).
 */
class GenerateQuoteDocument
{
    public function __construct(private readonly StoreDocument $store) {}

    /**
     * @param  array<string, mixed>  $snapshot  from BuildQuoteSnapshot
     */
    public function handle(User $actor, Quote $quote, array $snapshot): Document
    {
        $pdf = PdfRenderer::render('documents.quote', $this->viewData($quote, $snapshot));

        return $this->store->handle($quote, DocumentKind::Quote, 'quotes/'.$quote->id, $pdf, $snapshot, $actor);
    }

    /**
     * @param  array<string, mixed>  $snapshot
     * @return array<string, mixed>
     */
    public function viewData(Quote $quote, array $snapshot, bool $preview = false): array
    {
        $order = $quote->workOrder;

        return [
            ...$snapshot,
            'preview' => $preview,
            'logo' => LogoDataUri::for($snapshot['business']['logo_path'] ?? null),
            'public_qr' => ! $preview && $order->public_token !== null
                ? QrCode::png(AppUrl::route('public-status.show', ['token' => $order->public_token]))
                : null,
        ];
    }
}
