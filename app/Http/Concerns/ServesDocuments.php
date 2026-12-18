<?php

namespace App\Http\Concerns;

use App\Models\Document;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Serves a stored PDF from the private disk. The SHA-256 is checked on every
 * read: a missing or altered file is not served (404).
 */
trait ServesDocuments
{
    protected function servePdf(Request $request, Document $document, string $baseName): Response
    {
        $disk = Storage::disk('local');
        $contents = $disk->exists($document->path) ? $disk->get($document->path) : null;

        if (! is_string($contents) || ! hash_equals($document->sha256, hash('sha256', $contents))) {
            Log::critical('Documento ausente o alterado: no se sirve.', ['document_id' => $document->id]);

            abort(404);
        }

        $name = Str::ascii($baseName).'.pdf';

        return response($contents, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => ($request->boolean('download') ? 'attachment' : 'inline').'; filename="'.$name.'"',
            'Content-Length' => (string) strlen($contents),
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'no-store, private',
        ]);
    }
}
