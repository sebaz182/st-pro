<?php

use App\Enums\DocumentKind;
use App\Enums\QuoteDecisionChannel;
use App\Enums\QuoteKind;
use App\Enums\QuoteLineKind;
use App\Enums\QuoteStatus;
use App\Enums\VatMode;

test('cada caso de los enums del presupuesto tiene su texto en español', function (string $enum) {
    foreach ($enum::cases() as $case) {
        expect($case->label())->not->toContain('quotes.')->not->toContain('work_orders.');
    }
})->with([QuoteStatus::class, QuoteKind::class, VatMode::class, QuoteDecisionChannel::class, QuoteLineKind::class, DocumentKind::class]);

test('el personal nunca puede registrar el canal del link público', function () {
    expect(QuoteDecisionChannel::staffValues())->toBe(['counter', 'phone', 'whatsapp', 'email'])
        ->and(QuoteDecisionChannel::staffOptions())->toHaveCount(4);
});
