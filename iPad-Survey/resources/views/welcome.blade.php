<!DOCTYPE html>
<html lang="nl">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>{{ config('app.name', 'iPad Survey') }}</title>
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="min-h-screen bg-white font-sans text-firda-ink antialiased">
        <main class="mx-auto flex min-h-screen max-w-3xl flex-col justify-center px-6 py-16">
            <x-firda-mark />
            <h1 class="mt-6 font-serif text-[38px] font-normal leading-[43px] tracking-[-1.15px]">iPad Survey</h1>
            <p class="mt-3 max-w-xl text-[14px] font-light leading-[21px] text-firda-muted">Beheer iPad-kiosken, koppel workshops en verzamel feedback van bezoekers.</p>
            <div class="mt-8 flex flex-wrap gap-3">
                @auth
                    <a href="{{ route('dashboard') }}" class="btn-primary">Naar het dashboard</a>
                @else
                    <a href="{{ route('login') }}" class="btn-primary">Inloggen</a>
                    @if (Route::has('register'))
                        <a href="{{ route('register') }}" class="btn-secondary">Account aanmaken</a>
                    @endif
                @endauth
                <a href="{{ route('kiosk.pair') }}" class="btn-secondary">iPad koppelen</a>
            </div>
        </main>
    </body>
</html>
