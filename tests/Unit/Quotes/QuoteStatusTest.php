<?php

use App\Enums\QuoteStatus;

test('matriz de transiciones del presupuesto', function (QuoteStatus $from, array $allowed) {
    $expected = array_map(fn (QuoteStatus $s) => $s->value, $allowed);

    foreach (QuoteStatus::cases() as $to) {
        expect($from->canTransitionTo($to))->toBe(in_array($to->value, $expected, true), "{$from->value} -> {$to->value}");
    }
})->with([
    'draft' => [QuoteStatus::Draft, [QuoteStatus::Sent]],
    'sent' => [QuoteStatus::Sent, [QuoteStatus::Accepted, QuoteStatus::Rejected, QuoteStatus::Expired, QuoteStatus::Superseded]],
    'expired' => [QuoteStatus::Expired, [QuoteStatus::Accepted, QuoteStatus::Rejected, QuoteStatus::Superseded]],
    'accepted' => [QuoteStatus::Accepted, []],
    'rejected' => [QuoteStatus::Rejected, []],
    'superseded' => [QuoteStatus::Superseded, []],
]);

test('pendiente es enviado o vencido y final es aceptado, rechazado o reemplazado', function () {
    expect(array_values(array_filter(QuoteStatus::cases(), fn ($s) => $s->isPending())))->toBe([QuoteStatus::Sent, QuoteStatus::Expired])
        ->and(array_values(array_filter(QuoteStatus::cases(), fn ($s) => $s->isFinal())))->toBe([QuoteStatus::Accepted, QuoteStatus::Rejected, QuoteStatus::Superseded]);
});
