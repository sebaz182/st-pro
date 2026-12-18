@php
    $symbol = $business['currency_symbol'];
    $money = fn ($value) => $symbol.' '.number_format((float) $value, 2, ',', '.');
    $qty = fn ($value) => str_replace('.', ',', rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.'));
    $deviceName = collect([$device['type'], $device['brand'], $device['model'], $device['variant']])->filter()->implode(' ');
    $title = $quote['code'] ? $quote['kind_label'].' '.$quote['code'] : __('quotes.pdf.in_preparation');
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<title>{{ $title }}</title>
<style>
    @page { margin: 34px 40px; }
    body { margin: 0; font-family: 'DejaVu Sans', sans-serif; font-size: 10px; color: #111; line-height: 1.35; }
    table { width: 100%; border-collapse: collapse; }
    td, th { vertical-align: top; padding: 0; }
    h1 { font-size: 14px; margin: 0; }
    h2 { font-size: 8px; margin: 10px 0 2px; text-transform: uppercase; letter-spacing: .4px; color: #444; }
    .muted { color: #555; }
    .tag { text-align: right; }
    .code { font-size: 17px; font-weight: bold; }
    .logo { max-height: 46px; max-width: 150px; }
    .lines th { background: #eee; border-bottom: 1px solid #111; padding: 4px 5px; font-size: 8.5px; text-align: left; }
    .lines td { padding: 4px 5px; border-bottom: 1px solid #ccc; }
    .num { text-align: right; white-space: nowrap; }
    .totals td { padding: 2px 5px; }
    .due td { border-top: 1px solid #111; font-size: 12px; font-weight: bold; padding-top: 4px; }
    .sign { border-top: 1px solid #111; margin-top: 40px; padding-top: 2px; font-size: 8px; text-align: center; }
    img.qr { width: 84px; height: 84px; }
    .mark { position: fixed; top: 330px; left: 0; width: 100%; text-align: center; font-size: 110px; font-weight: bold; color: #e2e2e2; z-index: -1; }
    .banner { border: 1px solid #b00; color: #b00; text-align: center; font-weight: bold; padding: 3px; margin-bottom: 8px; }
</style>
</head>
<body>
@if ($preview)
    <div class="mark">{{ __('quotes.pdf.draft_mark') }}</div>
    <div class="banner">{{ __('quotes.pdf.draft_note') }}</div>
@endif

<table>
    <tr>
        <td style="width: 50%;">
            @if ($logo)<img class="logo" src="{{ $logo }}" alt="">@endif
            <h1>{{ $business['name'] }}</h1>
            @foreach ($business['blocks'] as $block)
                @foreach ($block['items'] as $item)
                    <div class="muted">{{ $item['value'] }}</div>
                @endforeach
            @endforeach
        </td>
        <td style="width: 50%;" class="tag">
            <div class="code">{{ $title }}</div>
            <div class="muted">{{ __('quotes.pdf.date') }}: {{ $quote['issued_on'] }}</div>
            <div class="muted">{{ __('quotes.pdf.order') }}: {{ $order['code'] }}</div>
        </td>
    </tr>
</table>

<table style="margin-top: 6px;">
    <tr>
        <td style="width: 50%;">
            <h2>{{ __('quotes.pdf.client') }}</h2>
            <div><strong>{{ $client['name'] }}</strong></div>
            @if ($client['document'])<div>{{ __('quotes.pdf.document') }}: {{ $client['document'] }}</div>@endif
            @if ($client['mobile_phone'])<div>{{ __('quotes.pdf.phone') }}: {{ $client['mobile_phone'] }}</div>@endif
        </td>
        <td style="width: 50%;">
            <h2>{{ __('quotes.pdf.device') }}</h2>
            <div><strong>{{ $deviceName }}</strong></div>
            @if ($device['serial_number'])<div>{{ $device['serial_label'] }}: {{ $device['serial_number'] }}</div>@endif
        </td>
    </tr>
</table>

@if ($diagnosis)
    <h2>{{ __('quotes.pdf.diagnosis') }}</h2>
    <div style="white-space: pre-line;">{{ $diagnosis }}</div>
@endif

<h2>{{ __('quotes.pdf.detail') }}</h2>
<table class="lines">
    <thead>
        <tr>
            <th>{{ __('quotes.pdf.description') }}</th>
            <th class="num" style="width: 11%;">{{ __('quotes.pdf.quantity') }}</th>
            <th class="num" style="width: 20%;">{{ __('quotes.pdf.unit_price') }}</th>
            <th class="num" style="width: 20%;">{{ __('quotes.pdf.amount') }}</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($quote['lines'] as $line)
            <tr>
                <td>{{ $line['description'] }}</td>
                <td class="num">{{ $qty($line['quantity']) }}</td>
                <td class="num">{{ $money($line['unit_price']) }}</td>
                <td class="num">{{ $money($line['line_total']) }}</td>
            </tr>
        @endforeach
    </tbody>
</table>

<table class="totals" style="width: 55%; margin-left: 45%; margin-top: 6px;">
    @if ($quote['vat_mode'] === 'itemized')
        <tr><td>{{ __('quotes.pdf.subtotal') }}</td><td class="num">{{ $money($quote['subtotal']) }}</td></tr>
        <tr><td>{{ __('quotes.pdf.vat', ['rate' => $qty($quote['vat_rate'])]) }}</td><td class="num">{{ $money($quote['vat_amount']) }}</td></tr>
    @endif
    <tr><td><strong>{{ __('quotes.pdf.total') }}</strong></td><td class="num"><strong>{{ $money($quote['total']) }}</strong></td></tr>
    @if ($quote['prices_text'])
        <tr><td colspan="2" class="muted" style="font-size: 8px;">{{ $quote['prices_text'] }}</td></tr>
    @endif
    @if ($quote['deduction_label'])
        <tr><td>{{ $quote['deduction_label'] }}</td><td class="num">- {{ $money($quote['deduction_amount']) }}</td></tr>
    @endif
    <tr class="due"><td>{{ __('quotes.pdf.amount_due') }}</td><td class="num">{{ $money($quote['amount_due']) }}</td></tr>
</table>

<table style="margin-top: 12px;">
    <tr>
        @if ($quote['valid_until'])
            <td style="width: 50%;"><strong>{{ __('quotes.pdf.valid_until') }}:</strong> {{ $quote['valid_until'] }}</td>
        @endif
        @if ($quote['estimated_delivery_on'])
            <td><strong>{{ __('quotes.pdf.estimated_delivery') }}:</strong> {{ $quote['estimated_delivery_on'] }}</td>
        @endif
    </tr>
</table>

@if ($quote['notes_for_client'])
    <h2>{{ __('quotes.pdf.notes') }}</h2>
    <div style="white-space: pre-line;">{{ $quote['notes_for_client'] }}</div>
@endif

<table style="margin-top: 14px;">
    <tr>
        <td style="width: 58%; padding-right: 16px;">
            <strong>{{ __('quotes.pdf.accept_title') }}</strong>
            <div class="sign">{{ __('quotes.pdf.accept_signature') }} &middot; {{ __('quotes.pdf.accept_date') }}</div>
        </td>
        <td style="width: 42%; text-align: right;">
            @if ($public_qr)
                <img class="qr" src="{{ $public_qr }}" alt="">
                <div class="muted" style="font-size: 7px;">{{ $quote['public_decision'] ? __('quotes.pdf.scan_and_answer') : __('quotes.pdf.scan') }}</div>
            @endif
        </td>
    </tr>
</table>

@if ($business['footer'])<div class="muted" style="font-size: 7.5px; margin-top: 10px;">{{ $business['footer'] }}</div>@endif
</body>
</html>
