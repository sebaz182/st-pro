<?php

namespace App\Actions\Quotes;

use App\Models\Quote;
use App\Support\PdfRenderer;

/**
 * PDF of a draft "on the fly" (docs/modulos/presupuestos.md 10): same template
 * with the DRAFT mark, no number and no QR. Nothing is stored.
 */
class RenderQuotePreview
{
    public function __construct(
        private readonly BuildQuoteSnapshot $snapshot,
        private readonly GenerateQuoteDocument $generate,
    ) {}

    public function handle(Quote $draft): string
    {
        $snapshot = $this->snapshot->handle($draft, draft: true);

        return PdfRenderer::render('documents.quote', $this->generate->viewData($draft, $snapshot, preview: true));
    }
}
