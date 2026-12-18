<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<title>{{ __('work_orders.label.title', ['code' => $code]) }}</title>
<style>
    @page { size: {{ $width_mm }}mm {{ $height_mm }}mm; margin: 0; }
    html, body { margin: 0; padding: 0; font-family: sans-serif; color: #000; background: #fff; }
    .page { box-sizing: border-box; width: {{ $width_mm }}mm; height: {{ $height_mm }}mm; padding: 1.5mm 2mm; overflow: hidden; display: flex; justify-content: space-between; }
    .code { font-size: {{ $compact ? '15' : '19' }}px; font-weight: bold; }
    .line { font-size: {{ $compact ? '6.5' : '8' }}pt; line-height: 1.25; }
    img { width: {{ $compact ? '13' : '18' }}mm; height: {{ $compact ? '13' : '18' }}mm; }
</style>
</head>
<body onload="window.print()">
<div class="page">
    <div>
        <div class="code">{{ $code }}</div>
        <div class="line"><strong>{{ $client }}</strong></div>
        @if (filled($phone))<div class="line">{{ $phone }}</div>@endif
        <div class="line">{{ $device }}</div>
        <div class="line">{{ $received_on }}</div>
    </div>
    <img src="{{ $qr }}" alt="">
</div>
</body>
</html>
