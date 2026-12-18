<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<meta name="referrer" content="no-referrer">
<link rel="icon" href="{{ asset('favicon.svg') }}">
<title>{{ __('work_orders.public.title') }} - {{ $business['name'] }}</title>
@include('public.partials.styles')
</head>
<body>
<main>
    <header>
        @if ($business['logo_url'])<img src="{{ $business['logo_url'] }}" alt="" class="logo">@endif
        <h1>{{ $business['name'] }}</h1>
    </header>

    @if (session('success'))<p class="flash ok" role="status">{{ session('success') }}</p>@endif
    @if (session('error'))<p class="flash error" role="alert">{{ session('error') }}</p>@endif
    @if ($errors->any())
        <div class="flash error" role="alert">
            @foreach ($errors->all() as $message)<p>{{ $message }}</p>@endforeach
        </div>
    @endif

    <section class="card">
        <p class="eyebrow">{{ __('work_orders.public.order') }}</p>
        <p class="code">{{ $code }}</p>
        <p class="status">{{ $status_label }}</p>
        <p>{{ $status_text }}</p>
        @if ($status_since)<p class="muted">{{ __('work_orders.public.since', ['date' => $status_since]) }}</p>@endif

        <dl>
            <dt>{{ __('work_orders.public.device') }}</dt>
            <dd>{{ $device }}</dd>
            <dt>{{ __('work_orders.public.received_on') }}</dt>
            <dd>{{ $received_on }}</dd>
            @if ($estimated_delivery_on)
                <dt>{{ __('work_orders.public.estimated') }}</dt>
                <dd>{{ $estimated_delivery_on }}</dd>
            @endif
            @if ($pickup_info)
                <dt>{{ __('work_orders.public.pickup') }}</dt>
                <dd class="pre">{{ $pickup_info }}</dd>
            @endif
        </dl>
    </section>

    @if ($quote)
        @include('public.partials.quote', ['quote' => $quote])
    @endif

    <footer>
        @foreach ($business['blocks'] as $block)
            @if ($block['key'] === 'contact' || $block['key'] === 'address')
                @foreach ($block['items'] as $item)
                    <p>{{ $item['value'] }}</p>
                @endforeach
            @endif
        @endforeach
    </footer>
</main>
</body>
</html>
