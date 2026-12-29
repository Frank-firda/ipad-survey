<!DOCTYPE html>
<html lang="nl">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <title>{{ config('app.name', 'iPad Survey') }}</title>
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="min-h-screen bg-white font-sans text-firda-ink antialiased">
        <main class="mx-auto flex min-h-screen max-w-xl flex-col justify-center px-6 py-16">
            <x-firda-mark />
            <h1 class="mt-6 font-serif text-[38px] font-normal leading-[43px] tracking-[-1.15px]">iPad Survey</h1>
            <p class="mt-3 text-[14px] font-light leading-[21px] text-firda-muted">Koppel deze iPad aan een instantie met de koppelcode.</p>

            @if (request('ontkoppeld') === '1')
                <div role="status" class="alert-success mt-6">Deze iPad is ontkoppeld. Voer de koppelcode opnieuw in om verder te gaan.</div>
            @endif

            <form method="POST" action="{{ route('kiosk.pair.store') }}" class="panel mt-8 p-6">
                @csrf
                @if ($errors->any() && ! $errors->has('pairing_code'))
                    <div role="alert" class="alert-error mb-4">{{ $errors->first() }}</div>
                @endif
                <label for="pairing_code" class="block text-[13px] font-semibold text-firda-ink">Koppelcode</label>
                <input id="pairing_code" name="pairing_code" type="text" value="{{ old('pairing_code') }}" placeholder="FIR-82K9-PQ4M" autocomplete="off" autocapitalize="characters" required class="mt-2 h-12 w-full px-4 font-mono text-lg font-semibold uppercase tracking-[0.12em] {{ $errors->has('pairing_code') ? 'border-firda-danger' : '' }}">
                @error('pairing_code')
                    <p class="mt-2 text-[13px] font-medium text-firda-danger">{{ $message }}</p>
                @enderror
                <button type="submit" class="btn-primary mt-4 h-12 w-full">Verbinden</button>
            </form>

            <div class="mt-4 flex flex-col gap-3">
                <a href="{{ route('public.answers') }}" class="btn-secondary h-12 w-full">Bekijk antwoorden</a>
                <a href="{{ route('login') }}" class="btn-secondary h-12 w-full">Beheer iPads</a>
            </div>
        </main>
    </body>
</html>
