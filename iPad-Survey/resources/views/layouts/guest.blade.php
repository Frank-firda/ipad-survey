<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ $title ?? 'Inloggen' }} · iPad Survey</title>

        <!-- Scripts -->
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="bg-white font-sans text-firda-ink antialiased">
        <div class="flex min-h-screen flex-col items-center justify-center bg-white px-4 py-10">
            <a href="{{ url('/') }}" class="mb-6 flex items-center gap-3">
                <x-firda-mark />
                <span class="leading-tight">
                    <span class="block text-[15px] font-semibold leading-5 text-firda-ink">iPad Survey</span>
                    <span class="block text-[11px] font-medium leading-[15px] text-firda-muted">Beheerportaal</span>
                </span>
            </a>

            <div class="w-full max-w-md overflow-hidden border border-firda-line bg-white px-6 py-6">
                {{ $slot }}
            </div>
        </div>
    </body>
</html>
