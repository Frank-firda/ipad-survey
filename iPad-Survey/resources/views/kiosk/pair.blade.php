<!DOCTYPE html>
<html lang="nl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>iPad koppelen · iPad Survey</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-white font-sans text-firda-ink">
    <main class="mx-auto flex min-h-screen max-w-2xl flex-col justify-center px-5 py-12">
        <div class="mx-auto w-full max-w-md">
            <div class="mb-8 text-center">
                <span class="mx-auto inline-flex"><x-firda-mark /></span>
                <p class="mt-4 text-sm font-semibold text-firda-primary">Feedbackkiosk</p>
                <h1 class="mt-2 font-serif text-[32px] font-normal leading-tight tracking-[-1px] text-firda-ink">Deze iPad koppelen</h1>
                <p class="mt-2 text-sm leading-6 text-firda-muted">Voer de koppelcode in die je van de beheerder hebt ontvangen.</p>
            </div>
            <form method="POST" action="{{ route('kiosk.pair.store') }}" class="panel p-6 sm:p-8">
                @csrf
                @if ($errors->any())
                    <div role="alert" class="alert-error mb-5">{{ $errors->first() }}</div>
                @endif
                <label for="pairing_code" class="block text-xs font-semibold text-firda-ink">Koppelcode</label>
                <input id="pairing_code" name="pairing_code" type="text" value="{{ old('pairing_code') }}" placeholder="FIR-82K9-PQ4M" autocomplete="off" autocapitalize="characters" required class="mt-2 h-12 w-full px-4 font-mono text-lg font-semibold uppercase tracking-[0.12em]">
                <button type="submit" class="btn-primary mt-5 h-12 w-full">Verbinden met enquête</button>
                <p class="mt-4 text-center text-xs text-firda-muted">De beheerder vindt de code bij de gegevens van de iPad-instantie.</p>
            </form>
        </div>
    </main>
</body>
</html>
