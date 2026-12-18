<?php

namespace App\Actions\Documents;

use App\Enums\DocumentKind;
use App\Models\Document;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Stores a rendered PDF as a new, immutable document: file in the private disk
 * (a new name each time, never overwritten) plus its row with the SHA-256 and
 * the snapshot. If the row cannot be written the file is removed. Shared by the
 * intake receipt and the quote.
 */
class StoreDocument
{
    public const DISK = 'local';

    /**
     * @param  string  $directory  below documents/, e.g. "work-orders/12"
     * @param  array<string, mixed>  $snapshot
     */
    public function handle(Model $parent, DocumentKind $kind, string $directory, string $pdf, array $snapshot, User $actor): Document
    {
        $path = 'documents/'.trim($directory, '/').'/'.Str::uuid()->toString().'.pdf';
        $disk = Storage::disk(self::DISK);

        if (! $disk->put($path, $pdf)) {
            throw new \RuntimeException('No se pudo guardar el documento.');
        }

        try {
            return DB::transaction(fn () => Document::query()->create([
                'documentable_type' => $parent->getMorphClass(),
                'documentable_id' => $parent->getKey(),
                'type' => $kind,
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
}
