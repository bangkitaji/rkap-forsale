<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full antialiased">
@php
    $brand = app(\App\Services\BrandSettingsService::class)->forFrontend();
@endphp
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <meta name="csrf-token" content="{{ csrf_token() }}" />
    <meta name="robots" content="noindex, nofollow" />

    <title inertia>{{ $brand['app_short_title'] }} — {{ $brand['company_name'] }}</title>

    <link rel="icon" type="image/png" href="{{ $brand['logos']['favicon'] }}" />

    @if (request()->routeIs('login'))
        <link rel="preload" as="image" href="{{ $brand['logos']['login'] }}" />
        <link rel="preload" as="image" href="{{ $brand['logos']['login_hero'] }}" />
    @endif

    <style>
        :root {
            --brand-primary: {{ $brand['theme_primary'] }};
            --brand-primary-rgb: {{ $brand['theme_primary_rgb'] }};
            --brand-dark: {{ $brand['theme_dark'] }};
            --brand-dark-rgb: {{ $brand['theme_dark_rgb'] }};
            --brand-accent: {{ $brand['theme_accent'] }};
            --brand-accent-rgb: {{ $brand['theme_accent_rgb'] }};
        }
    </style>

    @viteReactRefresh
    @vite(['resources/css/inertia.css', 'resources/js/inertia.tsx'])
    @inertiaHead
</head>
<body class="h-full bg-background text-foreground font-sans selection:bg-brand-primary/15 selection:text-brand-primary">
    @inertia
</body>
</html>
