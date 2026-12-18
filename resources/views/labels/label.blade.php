<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<title>{{ __('work_orders.label.title', ['code' => $code]) }}</title>
<style>
    @page { margin: 0; }
    html, body { margin: 0; padding: 0; }
    body { font-family: 'DejaVu Sans', sans-serif; color: #000; }
    /* dompdf adds the padding to the size: take it out so it is exactly one page. */
    .page { width: {{ $width_mm - 4 }}mm; height: {{ $height_mm - 4 }}mm; padding: 1.5mm 2mm; overflow: hidden; }
    table { width: 100%; border-collapse: collapse; }
    td { vertical-align: top; padding: 0; }
    .code { font-size: {{ $compact ? '15' : '19' }}px; font-weight: bold; }
    .line { font-size: {{ $compact ? '6.5' : '8' }}px; line-height: 1.25; }
    img { width: {{ $compact ? '13' : '18' }}mm; height: {{ $compact ? '13' : '18' }}mm; }
</style>
</head>
<body>
<div class="page">
    <table>
        <tr>
            <td>
                <div class="code">{{ $code }}</div>
                <div class="line"><strong>{{ $client }}</strong></div>
                @if (filled($phone))<div class="line">{{ $phone }}</div>@endif
                <div class="line">{{ $device }}</div>
                <div class="line">{{ $received_on }}</div>
            </td>
            <td style="width: {{ $compact ? '14' : '19' }}mm; text-align: right;"><img src="{{ $qr }}" alt=""></td>
        </tr>
    </table>
</div>
</body>
</html>
