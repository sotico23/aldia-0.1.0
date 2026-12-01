@php
    $settings = \App\Models\WebSetting::getSettings();
    $theme = $settings->themeColors();
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <title>{{ $title ?? 'Pruebas y Suscripciones' }}</title>
        @vite(['resources/css/app.css'])
        @livewireStyles
        <style nonce="{{ $cspNonce ?? '' }}">
            :root { --brand-primary: {{ $theme['primary'] }}; --brand-secondary: {{ $theme['secondary'] }}; --brand-accent: {{ $theme['accent'] }}; }
            [x-cloak] { display: none !important; }
        </style>
    </head>
    <body class="bg-transparent font-sans antialiased">
        <div class="p-1">
            {{ $slot }}
        </div>
        @livewireScripts
    </body>
</html>
