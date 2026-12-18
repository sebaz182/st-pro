<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<title>{{ $order['code'] }}</title>
<style>
    @page { margin: 22px 28px; }
    body { margin: 0; font-family: 'DejaVu Sans', sans-serif; font-size: 9px; color: #111; line-height: 1.3; }
    table { width: 100%; border-collapse: collapse; }
    td { vertical-align: top; padding: 0; }
    h1 { font-size: 12px; margin: 0; }
    h2 { font-size: 8px; margin: 5px 0 1px; text-transform: uppercase; letter-spacing: .4px; color: #444; }
    .copy { height: 480px; overflow: hidden; }
    .tag { text-align: right; padding-right: 3px; font-weight: bold; font-size: 9px; }
    .muted { color: #555; }
    .code { font-size: 15px; font-weight: bold; }
    .box { border: 1px solid #111; padding: 3px 6px; text-align: center; }
    .box strong { font-size: 14px; letter-spacing: 2px; }
    .cut { border-top: 1px dashed #666; margin: 6px 0; text-align: center; font-size: 7px; color: #666; padding-top: 1px; }
    .check td { padding: 0 6px 0 0; font-size: 8.5px; }
    .logo { max-height: 34px; max-width: 120px; }
    .sign { border-top: 1px solid #111; margin-top: 22px; padding-top: 1px; font-size: 7px; text-align: center; }
    img.qr { width: 58px; height: 58px; }
</style>
</head>
<body>
@include('documents.partials.intake-copy', ['copy' => 'client'])
<div class="cut">&#9986; {{ __('work_orders.receipt.cut_here') }}</div>
@include('documents.partials.intake-copy', ['copy' => 'workshop'])
</body>
</html>
