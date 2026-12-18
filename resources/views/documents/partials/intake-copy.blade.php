@php
    $isClient = $copy === 'client';
    $deviceName = collect([$device['type'], $device['brand'], $device['model'], $device['variant']])->filter()->implode(' ');
@endphp
<div class="copy">
    <table>
        <tr>
            <td style="width: 45%;">
                @if ($logo)<img class="logo" src="{{ $logo }}" alt="">@endif
                <h1>{{ $business['name'] }}</h1>
                @foreach ($business['blocks'] as $block)
                    @foreach ($block['items'] as $item)
                        <div class="muted">{{ $item['value'] }}</div>
                    @endforeach
                @endforeach
            </td>
            <td style="width: 55%;" class="tag">
                <div>{{ __('work_orders.receipt.title') }} &mdash; {{ $isClient ? __('work_orders.receipt.client_copy') : __('work_orders.receipt.workshop_copy') }}</div>
                <div class="code">{{ $order['code'] }}</div>
                <div class="muted" style="font-weight: normal;">{{ __('work_orders.receipt.date') }}: {{ $order['received_at'] }}@if ($order['received_by']) &middot; {{ __('work_orders.receipt.received_by') }}: {{ $order['received_by'] }}@endif</div>
            </td>
        </tr>
    </table>

    <table>
        <tr>
            <td style="width: 50%;">
                <h2>{{ __('work_orders.receipt.client') }}</h2>
                <div><strong>{{ $client['name'] }}</strong></div>
                @if ($client['document'])<div>{{ __('work_orders.receipt.document') }}: {{ $client['document'] }}</div>@endif
                @if ($client['mobile_phone'])<div>{{ __('work_orders.receipt.phone') }}: {{ $client['mobile_phone'] }}</div>@endif
                @if ($order['brought_by_name'])<div>{{ __('work_orders.receipt.brought_by') }}: {{ $order['brought_by_name'] }}@if ($order['brought_by_phone']) ({{ $order['brought_by_phone'] }})@endif</div>@endif
            </td>
            <td style="width: 50%;">
                <h2>{{ __('work_orders.receipt.device') }}</h2>
                <div><strong>{{ $deviceName }}</strong></div>
                @if ($device['serial_number'])<div>{{ $device['serial_label'] }}: {{ $device['serial_number'] }}</div>@endif
                @if ($accessories || $accessories_other)
                    <div>{{ __('work_orders.receipt.accessories') }}: {{ collect([...$accessories, $accessories_other])->filter()->implode(', ') }}</div>
                @endif
            </td>
        </tr>
    </table>

    <h2>{{ __('work_orders.receipt.problem') }}</h2>
    <div>{{ $problem['description'] }}</div>
    @if ($problem['faults'])<div class="muted">{{ implode(' · ', $problem['faults']) }}</div>@endif

    @if ($checklist)
        <h2>{{ __('work_orders.receipt.checklist') }}</h2>
        <table class="check">
            @foreach (array_chunk($checklist, 3) as $row)
                <tr>
                    @foreach ($row as $item)
                        <td style="width: 33%;"><strong>{{ $item['label'] }}:</strong> {{ $item['result_label'] }}@if ($item['note']) ({{ $item['note'] }})@endif</td>
                    @endforeach
                    @for ($i = count($row); $i < 3; $i++)<td></td>@endfor
                </tr>
            @endforeach
        </table>
    @endif

    @if ($physical_condition)
        <h2>{{ __('work_orders.receipt.physical_condition') }}</h2>
        <div>{{ $physical_condition }}</div>
    @endif

    <div style="margin-top: 3px;">
        {{ $data_backup_authorized ? __('work_orders.receipt.backup_yes') : __('work_orders.receipt.backup_no') }}
        {{ $password_informed ? __('work_orders.receipt.password_yes') : __('work_orders.receipt.password_no') }}
        @if ($diagnosis['fee_text'])<strong>{{ __('work_orders.receipt.diagnosis') }}: {{ $diagnosis['fee_text'] }}.</strong>@endif
    </div>

    <table style="margin-top: 4px;">
        <tr>
            <td style="width: 62%; padding-right: 8px;">
                <div class="muted" style="font-size: 6.5px;"><strong>{{ __('work_orders.receipt.terms') }}.</strong> {{ $terms }}</div>
                @if (! $isClient)
                    <div class="sign" style="width: 55%;">{{ __('work_orders.receipt.signature') }} &middot; {{ __('work_orders.receipt.signature_name') }}</div>
                @endif
            </td>
            <td style="width: 38%; text-align: right;">
                @if ($isClient)
                    @if ($pickup_code)
                        <div class="box"><div>{{ __('work_orders.receipt.pickup_code') }}</div><strong>{{ $pickup_code }}</strong><div class="muted" style="font-size: 6px;">{{ __('work_orders.receipt.pickup_code_help') }}</div></div>
                    @endif
                    @if ($public_qr)
                        <img class="qr" src="{{ $public_qr }}" alt="">
                        <div class="muted" style="font-size: 6px;">{{ __('work_orders.receipt.follow_online') }}</div>
                    @endif
                @else
                    <img class="qr" src="{{ $internal_qr }}" alt="">
                    <div class="muted" style="font-size: 6px;">{{ __('work_orders.receipt.internal_qr') }}</div>
                @endif
            </td>
        </tr>
    </table>

    @if ($business['footer'])<div class="muted" style="font-size: 6.5px; margin-top: 3px;">{{ $business['footer'] }}</div>@endif
</div>
