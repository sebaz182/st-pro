<!DOCTYPE html>
@php
    $business = \App\Models\BusinessProfile::current();
    $theme = \App\Support\BrandTheme::effectiveTheme(auth()->user(), request()->cookie('theme'));
    $favicon = $business->logoRasterUrl() ?? $business->logoUrl();
@endphp
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="{{ \App\Support\BrandTheme::htmlClasses($theme) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        <title inertia>{{ $business->name }}</title>

        {{-- Without a logo, the neutral icon (otherwise browsers ask for a missing /favicon.ico). --}}
        <link rel="icon" href="{{ $favicon ?? asset('favicon.svg') }}">

        {{-- PWA: dynamic manifest (name and color of the business) and icons. --}}
        <link rel="manifest" href="{{ route('pwa.manifest') }}">
        <meta name="theme-color" content="{{ preg_match('/\A#[0-9A-Fa-f]{6}\z/', (string) $business->brand_color) ? $business->brand_color : '#1f2937' }}">
        <link rel="apple-touch-icon" href="{{ route('pwa.icon', ['size' => 192]) }}">

        {{-- Brand colors and company theme: CSS variables computed on the server (only numeric values are printed). --}}
        <style id="brand-theme">{!! \App\Support\BrandTheme::css() !!}</style>

        @if ($theme === 'system')
            <script>
                if (window.matchMedia('(prefers-color-scheme: dark)').matches) {
                    document.documentElement.classList.add('dark');
                }
            </script>
        @endif

        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=instrument-sans:400,500,600" rel="stylesheet" />

        @routes
        @vite(['resources/js/app.ts'])
        @inertiaHead
    </head>
    <body class="font-sans antialiased">
        @inertia
    </body>
</html>
