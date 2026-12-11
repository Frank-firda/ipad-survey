<!DOCTYPE html>
<html lang="nl">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <title>Antwoorden · {{ $instance->name }}</title>
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="min-h-screen bg-white font-sans text-firda-ink antialiased">
        @php
            $answerTotal = collect($distributions)->sum('total');
        @endphp
        <div class="h-1.5 bg-firda-sidebar"></div>
        <header class="flex h-[62px] items-center justify-between gap-4 border-b border-firda-line bg-white px-4 sm:px-6 lg:px-[68px]">
            <a href="{{ route('home') }}" class="flex min-w-0 items-center gap-2.5">
                <x-firda-mark />
                <span class="min-w-0 leading-tight">
                    <span class="block truncate text-[15px] font-semibold leading-5 text-firda-ink">iPad Survey</span>
                    <span class="block text-[11px] font-medium leading-[15px] text-firda-muted">Antwoorden</span>
                </span>
            </a>
            <form method="POST" action="{{ route('public.answers.clear') }}" class="shrink-0">
                @csrf
                <button type="submit" class="btn-secondary">Andere koppelcode</button>
            </form>
        </header>

        <main class="mx-auto flex w-full max-w-[1344px] flex-col gap-[23px] px-4 pb-8 pt-10 sm:px-6 lg:px-[68px] lg:pt-16">
            <div class="flex flex-col gap-[5px]">
                <h1 class="font-serif text-[32px] font-normal leading-[40px] tracking-[-1.15px] text-firda-ink sm:text-[38px] sm:leading-[43px]">{{ $instance->name }}</h1>
                @if ($instance->description)
                    <p class="max-w-3xl text-[14px] font-light leading-[21px] text-firda-muted">{{ $instance->description }}</p>
                @endif
            </div>

            <section class="panel flex flex-col gap-5 px-[23px] py-5">
                <div>
                    <p class="text-[11px] font-semibold leading-4 text-firda-muted">Geselecteerde workshops</p>
                    @forelse ($instance->workshopOptions as $workshop)
                        <p class="mt-1 flex items-center gap-[7px] text-[13px] font-medium leading-[18px] text-firda-ink">
                            <svg class="h-3.5 w-3.5 text-firda-primary" viewBox="0 0 14 14" fill="none" aria-hidden="true"><path d="M2.5 7.2 5.4 10 11.5 3.8" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg>
                            {{ $workshop->text }}
                        </p>
                    @empty
                        <p class="mt-1 text-sm text-firda-muted">Er zijn geen workshops gekoppeld.</p>
                    @endforelse
                </div>
                <div class="flex flex-wrap items-center justify-between gap-3 border-l-4 border-firda-primary bg-firda-mist px-[13px] py-3">
                    <div class="min-w-0">
                        <p class="text-[10px] font-semibold tracking-[1.2px] text-firda-primary">KOPPELCODE</p>
                        <p class="font-mono text-[24px] font-semibold leading-[31px] tracking-[1.2px] text-firda-ink">{{ $instance->pairing_code }}</p>
                    </div>
                    <x-copy-button :text="$instance->pairing_code" />
                </div>
            </section>

            <section class="flex flex-col gap-4">
                <div class="flex flex-wrap items-end justify-between gap-3">
                    <h2 class="font-serif text-[29px] font-normal leading-[34px] text-firda-ink">Antwoorden</h2>
                    <p class="text-[13px] font-semibold leading-[19px] text-firda-muted">{{ $answerTotal }} {{ $answerTotal === 1 ? 'antwoord' : 'antwoorden' }}</p>
                </div>
                <div class="flex flex-col gap-4">
                    @foreach ($distributions as $group)
                        <x-answer-distribution-card :group="$group" />
                    @endforeach
                </div>
            </section>

            <section class="panel">
                <div class="hidden grid-cols-[1.2fr_1fr_1fr] gap-3 bg-firda-line px-[18px] py-[13px] text-[13px] font-semibold leading-[18px] text-firda-primary sm:grid">
                    <span>Datum en tijd</span>
                    <span>Workshop</span>
                    <span>Antwoord</span>
                </div>
                @forelse ($responses as $response)
                    <div class="grid grid-cols-1 gap-1 border-t border-[#d8e3dc] px-[18px] py-[9px] text-[13px] leading-[19px] sm:grid-cols-[1.2fr_1fr_1fr] sm:gap-3 {{ $loop->even ? 'bg-[#f7f9f7]' : 'bg-white' }}">
                        <span class="text-firda-muted"><span class="font-semibold text-firda-primary sm:hidden">Datum en tijd · </span>{{ $response->created_at->format('d-m-Y H:i') }}</span>
                        <span class="text-firda-muted"><span class="font-semibold text-firda-primary sm:hidden">Workshop · </span>{{ $response->workshopOption?->text ?? '—' }}</span>
                        <span class="text-firda-muted"><span class="font-semibold text-firda-primary sm:hidden">Antwoord · </span>{{ $response->answer_text }}</span>
                    </div>
                @empty
                    <p class="px-[18px] py-8 text-center text-sm text-firda-muted">Er zijn nog geen antwoorden voor deze iPad.</p>
                @endforelse
            </section>
            <div>{{ $responses->links() }}</div>
        </main>
    </body>
</html>
