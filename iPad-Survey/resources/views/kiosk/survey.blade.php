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
    x-data="kioskSurvey(@js($kioskState))"
>
    @php
        $answerColors = [
            'zeer ontevreden' => '#e68080',
            'ontevreden' => '#f2ad72',
            'tevreden' => '#f5d977',
            'zeer tevreden' => '#85c69a',
        ];
        $fallbackColors = ['#e68080', '#f2ad72', '#f5d977', '#85c69a'];
        $colorFor = function (string $text, int $index, int $count) use ($answerColors, $fallbackColors): string {
            $labelKey = mb_strtolower(trim($text));

            return $answerColors[$labelKey]
                ?? $fallbackColors[(int) round($index * (count($fallbackColors) - 1) / max($count - 1, 1))];
        };
        $kioskPrompts = [
            'mismatch' => ['role' => 'alert', 'class' => 'bg-[#fff2bf] text-[#a12c28]', 'text' => 'Deze beoordeling hoort niet bij de gekozen workshop. Kies een andere beoordeling.'],
            'need-workshop' => ['role' => 'alert', 'class' => 'bg-[#fff2bf] text-[#a12c28]', 'text' => 'Selecteer een workshop.'],
            'need-rating' => ['role' => 'alert', 'class' => 'bg-[#fff2bf] text-[#a12c28]', 'text' => 'Selecteer een beoordeling.'],
        ];
        $selectedWorkshopId = (string) $kioskState['workshopId'];
    @endphp

    <form
        x-ref="form"
        method="POST"
        action="{{ route('kiosk.response.store') }}"
        class="flex h-dvh select-none flex-col"
        :class="{ 'pointer-events-none': sending }"
        @submit="onSubmit($event)"
    >
        @csrf
        <input type="hidden" name="answer_option_id" :value="answerId">

        @php
            $kioskHeader = trim((string) $instance->header_text);
            $kioskQuestion = trim((string) $instance->question_text);
        @endphp
        <header class="flex min-h-16 shrink-0 flex-col items-center justify-center gap-1 border-b border-[#dcdcdc] bg-white px-6 py-3 sm:px-16">
            @if ($kioskHeader !== '' && $kioskHeader !== $kioskQuestion)
                <p data-kiosk-header class="text-center text-[18px] font-semibold leading-tight tracking-[-0.4px] text-[#242424] sm:text-[22px]">{{ $instance->header_text }}</p>
            @endif
            <h1 class="text-center text-[28px] font-semibold leading-none tracking-[-1px] text-[#242424] sm:text-[38px]">
                {{ $instance->question_text ?: 'Aan welke workshop heb je meegedaan?' }}
            </h1>
        </header>

        @foreach ($kioskPrompts as $key => $prompt)
            <div
                x-cloak
                x-show="message === '{{ $key }}'"
                role="{{ $prompt['role'] }}"
                class="shrink-0 px-6 py-2 text-center text-sm font-semibold {{ $prompt['class'] }}"
            >{{ $prompt['text'] }}</div>
        @endforeach

        @if ($errors->any() || session('response_error'))
            <div role="alert" class="shrink-0 bg-[#fff2bf] px-6 py-2 text-center text-sm font-semibold text-[#a12c28]">
                {{ $errors->first() ?: session('response_error') }}
            </div>
        @endif

        <div
            x-cloak
            x-show="notice"
            role="alert"
            aria-live="assertive"
            aria-atomic="true"
            class="shrink-0 bg-[#fff2bf] px-6 py-2 text-center text-sm font-semibold text-[#a12c28]"
            x-text="notice"
        ></div>

        @if ($instance->workshopOptions->isNotEmpty())
            <fieldset class="grid min-h-0 flex-1" style="grid-template-columns: repeat({{ $instance->workshopOptions->count() }}, minmax(0, 1fr));">
                <legend class="sr-only">Workshop</legend>
                @foreach ($instance->workshopOptions as $workshop)
                    <label class="flex cursor-pointer touch-manipulation flex-col items-center justify-center gap-3 border-b border-[#b8b8b8] px-3 py-4 text-center text-[18px] leading-normal text-[#242424] {{ $loop->first ? '' : 'border-l' }}" :class="workshopId === '{{ $workshop->id }}' ? 'bg-[#e8e8e8] font-semibold' : 'bg-white font-normal'">
                        <input
                            type="radio"
                            name="workshop_option_id"
                            value="{{ $workshop->id }}"
                            class="sr-only"
                            @checked($selectedWorkshopId === (string) $workshop->id)
                            @change="chooseWorkshop($event.target.value)"
                            :checked="workshopId === '{{ $workshop->id }}'"
                        >
                        <span>{{ $workshop->text }}</span>
                        <span class="grid size-[22px] place-items-center rounded-full border-[1.5px] border-[#b8b8b8]" aria-hidden="true">
                            <span class="size-2.5 rounded-full bg-[#242424]" :class="workshopId === '{{ $workshop->id }}' ? 'opacity-100' : 'opacity-0'"></span>
                        </span>
                    </label>
                @endforeach
            </fieldset>

            <div
                class="flex min-h-0 flex-1"
                role="group"
                aria-label="Beoordeling"
                x-show="!workshopId"
                @if ($selectedWorkshopId !== '') style="display: none" @endif
            >
                @foreach ($idleRatings as $text)
                    @include('kiosk.partials.rating-button', [
                        'text' => $text,
                        'color' => $colorFor($text, $loop->index, count($idleRatings)),
                        'first' => $loop->first,
                    ])
                @endforeach
            </div>

            @foreach ($instance->workshopOptions as $workshop)
                @php
                    $workshopAnswers = $workshop->answerOptions->values();
                    $showWorkshopRatings = $selectedWorkshopId === (string) $workshop->id;
                @endphp
                <div
                    class="flex min-h-0 flex-1"
                    role="group"
                    aria-label="Beoordeling"
                    x-show="workshopId === '{{ $workshop->id }}'"
                    @unless ($showWorkshopRatings) style="display: none" @endunless
                >
                    @foreach ($workshopAnswers as $option)
                        @include('kiosk.partials.rating-button', [
                            'text' => $option->text,
                            'color' => $colorFor($option->text, $loop->index, $workshopAnswers->count()),
                            'first' => $loop->first,
                        ])
                    @endforeach
                </div>
            @endforeach
        @endif
    </form>

    <div
        x-cloak
        x-show="sent"
        role="status"
        aria-live="polite"
        class="fixed inset-0 z-50 flex items-center justify-center bg-[#00000066]"
    >
        <img src="{{ asset('images/survey/checkmark.png') }}" alt="" class="h-[228px] w-auto max-w-[80vw] object-contain">
        <span class="sr-only">Je antwoord is opgeslagen.</span>
    </div>
</body>
</html>
