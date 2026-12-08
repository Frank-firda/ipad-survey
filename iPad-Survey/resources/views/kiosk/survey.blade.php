<!DOCTYPE html>
<html lang="nl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $instance->question_text ?: 'Feedback geven' }} · iPad Survey</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body
    class="h-dvh overflow-hidden bg-[#f3f3f3] font-['Inter'] text-[#242424] antialiased"
    x-data="{ sent: @js((bool) session('response_saved')), selected: @js((string) old('workshop_option_id', '')), missing: false }"
    x-init="if (sent) setTimeout(() => sent = false, 1800)"
>
    @php
        $sentiment = [
            'zeer ontevreden' => 0, 'very bad' => 0, 'zeer slecht' => 0, 'not helpful' => 0,
            'ontevreden' => 1, 'unsatisfied' => 1, 'slecht' => 1, 'bad' => 1,
            'neutraal' => 2, 'neutral' => 2, 'average' => 2,
            'tevreden' => 3, 'satisfied' => 3, 'goed' => 3, 'good' => 3, 'helpful' => 3,
            'zeer tevreden' => 4, 'zeer goed' => 4, 'very good' => 4, 'excellent' => 4, 'very helpful' => 4,
        ];
        $answers = $instance->answerOptions;
        $known = $answers->every(fn ($option) => array_key_exists(mb_strtolower($option->text), $sentiment));
        if ($known && $answers->isNotEmpty()) {
            $answers = $answers->sortBy(fn ($option) => $sentiment[mb_strtolower($option->text)])->values();
        }
        $answerCount = max($answers->count(), 1);
        $palette = ['#e68080', '#f2ad72', '#f5d977', '#85c69a'];
        $workshopCount = $instance->workshopOptions->count();
    @endphp

    <form method="POST" action="{{ route('kiosk.response.store') }}" class="flex h-dvh flex-col" @submit="if (@js($workshopCount > 0) && !selected) { $event.preventDefault(); missing = true }">
        @csrf
        <header class="flex min-h-16 shrink-0 items-center justify-center border-b border-[#dcdcdc] bg-white px-6 py-3 sm:px-16">
            <h1 class="text-center text-[28px] font-semibold leading-tight tracking-[-1px] sm:text-[38px]">
                {{ $instance->question_text ?: 'Aan welke workshop heb je mee gedaan?' }}
            </h1>
        </header>

        <div x-cloak x-show="missing" role="alert" class="shrink-0 bg-[#fff2bf] px-6 py-2 text-center text-sm font-semibold text-[#a12c28]">Selecteer eerst een workshop.</div>

        @if ($errors->any() || session('response_error'))
            <div role="alert" class="shrink-0 bg-[#fff2bf] px-6 py-2 text-center text-sm font-semibold text-[#a12c28]">
                {{ $errors->first() ?: session('response_error') }}
            </div>
        @endif

        @if ($workshopCount > 0)
            <fieldset class="grid min-h-0 flex-1" style="grid-template-columns: repeat({{ $workshopCount }}, minmax(0, 1fr));">
                <legend class="sr-only">Workshop</legend>
                @foreach ($instance->workshopOptions as $workshop)
                    <label class="flex cursor-pointer flex-col items-center justify-center gap-3 border-b border-[#b8b8b8] px-3 py-4 text-center text-[18px] {{ $loop->first ? '' : 'border-l' }}" :class="selected === '{{ $workshop->id }}' ? 'bg-[#e8e8e8] font-semibold' : 'bg-white font-normal'">
                        <input type="radio" name="workshop_option_id" value="{{ $workshop->id }}" class="sr-only" @checked((string) old('workshop_option_id') === (string) $workshop->id) @change="selected = $event.target.value; missing = false">
                        <span>{{ $workshop->text }}</span>
                        <span class="grid size-[22px] place-items-center rounded-full border-[1.5px] border-[#b8b8b8]" aria-hidden="true">
                            <span class="size-2.5 rounded-full bg-[#242424]" :class="selected === '{{ $workshop->id }}' ? 'opacity-100' : 'opacity-0'"></span>
                        </span>
                    </label>
                @endforeach
            </fieldset>
        @endif

        <div class="flex min-h-0 flex-1">
            @foreach ($answers as $option)
                @php
                    $colorIndex = (int) round($loop->index * (count($palette) - 1) / max($answerCount - 1, 1));
                @endphp
                <button
                    type="submit"
                    name="answer_option_id"
                    value="{{ $option->id }}"
                    class="flex flex-1 items-center justify-center px-4 text-center text-[22px] font-semibold leading-none text-[#242424] sm:text-[24px] {{ $loop->first ? '' : 'border-l border-[#b8b8b8]' }}"
                    style="background-color: {{ $palette[$colorIndex] }}"
                >{{ $option->text }}</button>
            @endforeach
        </div>
    </form>

    <div
        x-cloak
        x-show="sent"
        role="status"
        aria-live="polite"
        class="fixed inset-0 z-50 flex items-center justify-center bg-black/40"
    >
        <svg class="h-52 w-52 text-[#43c463]" viewBox="0 0 120 120" fill="none" aria-hidden="true">
            <circle cx="60" cy="60" r="46" stroke="currentColor" stroke-width="8"/>
            <path d="M36 62.5 52 78 86 42" stroke="currentColor" stroke-width="8" stroke-linecap="round" stroke-linejoin="round"/>
        </svg>
        <span class="sr-only">Je antwoord is opgeslagen.</span>
    </div>
</body>
</html>
