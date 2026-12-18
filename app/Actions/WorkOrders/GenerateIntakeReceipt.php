<?php

namespace App\Actions\WorkOrders;

use App\Enums\DocumentKind;
use App\Models\Document;
use App\Models\User;
use App\Models\WorkOrder;
use App\Support\AppUrl;
use App\Support\PdfRenderer;
use App\Support\QrCode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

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
    public const DISK = 'local';

    public function __construct(private readonly BuildIntakeReceiptSnapshot $buildSnapshot) {}

    public function handle(User $actor, WorkOrder $order): Document
    {
        $snapshot = $this->buildSnapshot->handle($order);
        $pdf = PdfRenderer::render('documents.intake-receipt', $this->viewData($order, $snapshot));

        $path = 'documents/work-orders/'.$order->id.'/'.Str::uuid()->toString().'.pdf';
        $disk = Storage::disk(self::DISK);

        if (! $disk->put($path, $pdf)) {
            throw new \RuntimeException('No se pudo guardar el comprobante.');
        }

        try {
            return DB::transaction(fn () => Document::query()->create([
                'documentable_type' => $order->getMorphClass(),
                'documentable_id' => $order->id,
                'type' => DocumentKind::IntakeReceipt,
                'path' => $path,
                'sha256' => hash('sha256', $pdf),
                'size' => strlen($pdf),
                'snapshot' => $snapshot,
                'created_by' => $actor->id,
            ]));
        } catch (Throwable $e) {
            $disk->delete($path);

            throw $e;
        }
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
            'logo' => $this->logo($snapshot['business']['logo_path'] ?? null),
            // Client's copy only.
            'pickup_code' => $order->pickup_code,
            'public_qr' => $order->public_token !== null ? QrCode::png(AppUrl::route('public-status.show', ['token' => $order->public_token])) : null,
            'internal_qr' => QrCode::png(AppUrl::route('work-orders.short', ['number' => $order->number])),
        ];
    }

    private function logo(?string $path): ?string
    {
        if ($path === null || ! Storage::disk(self::DISK)->exists($path)) {
            return null;
        }

        $mime = str_ends_with($path, '.jpg') ? 'image/jpeg' : 'image/png';

        return 'data:'.$mime.';base64,'.base64_encode((string) Storage::disk(self::DISK)->get($path));
    }
}
