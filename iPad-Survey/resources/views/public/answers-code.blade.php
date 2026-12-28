<!DOCTYPE html>
<html lang="nl">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <title>Bekijk antwoorden · iPad Survey</title>
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="min-h-screen bg-white font-sans text-firda-ink antialiased">
        <main class="mx-auto flex min-h-screen max-w-xl flex-col justify-center px-6 py-16">
            <a href="{{ route('home') }}" class="inline-flex"><x-firda-mark /></a>
            <p class="mt-4">
                <a href="{{ route('home') }}" class="text-[13px] font-semibold text-firda-primary underline underline-offset-2">Terug</a>
            </p>
            <h1 class="mt-6 font-serif text-[38px] font-normal leading-[43px] tracking-[-1.15px]">Bekijk antwoorden</h1>
            <p class="mt-3 text-[14px] font-light leading-[21px] text-firda-muted">Voer de koppelcode in van de iPad waarvan je de antwoorden wilt zien.</p>

            <form method="POST" action="{{ route('public.answers.lookup') }}" class="panel mt-8 p-6">
                @csrf
                @if ($errors->any() && ! $errors->has('pairing_code'))
                    <div role="alert" class="alert-error mb-4">{{ $errors->first() }}</div>
                @endif
                <label for="pairing_code" class="block text-[13px] font-semibold text-firda-ink">Koppelcode</label>
                <input id="pairing_code" name="pairing_code" type="text" value="{{ old('pairing_code') }}" placeholder="FIR-82K9-PQ4M" autocomplete="off" autocapitalize="characters" required class="mt-2 h-12 w-full px-4 font-mono text-lg font-semibold uppercase tracking-[0.12em] {{ $errors->has('pairing_code') ? 'border-firda-danger' : '' }}">
                @error('pairing_code')
                    <p class="mt-2 text-[13px] font-medium text-firda-danger">{{ $message }}</p>
                @enderror
                <button type="submit" class="btn-primary mt-4 h-12 w-full">Toon antwoorden</button>
            </form>
        </main>
    </body>
</html>
