<!DOCTYPE html>
<html lang="nl">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>@yield('title') · iPad Survey</title>
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="min-h-screen bg-white font-sans text-firda-ink antialiased">
        <main class="mx-auto flex min-h-screen max-w-xl flex-col justify-center px-6 py-16">
            <p class="text-[13px] font-semibold text-firda-primary">iPad Survey</p>
            <h1 class="mt-3 font-serif text-[38px] font-normal leading-[43px] tracking-[-1.15px]">@yield('heading')</h1>
            <p class="mt-3 text-[14px] font-light leading-[21px] text-firda-muted">@yield('message')</p>
            <a href="{{ url('/') }}" class="btn-primary mt-8 w-fit">Terug naar start</a>
        </main>
    </body>
</html>
