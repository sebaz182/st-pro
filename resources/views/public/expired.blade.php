<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<meta name="referrer" content="no-referrer">
<link rel="icon" href="{{ asset('favicon.svg') }}">
<title>{{ __('quotes.public.expired_page_title') }}</title>
@include('public.partials.styles')
</head>
<body>
<main>
    <section class="card">
        <h1>{{ __('quotes.public.expired_page_title') }}</h1>
        <p>{{ __('quotes.public.expired_page') }}</p>
        <p><a class="button" href="{{ route('public-status.show', ['token' => $token]) }}">{{ __('quotes.public.reload') }}</a></p>
    </section>
</main>
</body>
</html>
