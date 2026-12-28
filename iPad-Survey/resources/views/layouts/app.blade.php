<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ $title ?? 'Beheer' }} · iPad Survey</title>

        <!-- Scripts -->
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="bg-white font-sans text-firda-ink antialiased">
        <div class="min-h-screen bg-white">
            @include('layouts.navigation')

            <main class="min-h-screen md:ml-[72px] xl:ml-[232px]">
                {{ $slot }}
            </main>
        </div>
    </body>
</html>
