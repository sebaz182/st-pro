<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<meta name="referrer" content="no-referrer">
<link rel="icon" href="{{ asset('favicon.svg') }}">
<title>{{ __('work_orders.public.not_found_title') }}</title>
@include('public.partials.styles')
</head>
<body>
<main>
    <section class="card">
        <h1>{{ __('work_orders.public.not_found_title') }}</h1>
        <p>{{ __('work_orders.public.not_found') }}</p>
    </section>
</main>
</body>
</html>
