<!DOCTYPE html>
<html lang="nl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $instance->question_text ?: 'Feedback geven' }} · iPad Survey</title>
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
            'need-workshop' => ['role' => 'alert', 'class' => 'bg-[#fff2bf] text-[#a12c28]', 'text' => 'Selecteer een workshop.'],
            'need-rating' => ['role' => 'alert', 'class' => 'bg-[#fff2bf] text-[#a12c28]', 'text' => 'Selecteer een beoordeling.'],
        ];
        $instanceAnswers = $instance->answerOptions->values();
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

        <div
            x-cloak
            x-show="waitingCount > 0"
            class="flex shrink-0 flex-wrap items-center justify-center gap-x-3 gap-y-1 border-b border-[#dcdcdc] bg-white px-4 py-1.5 text-center text-xs font-medium text-[#4f6261]"
            aria-live="polite"
            aria-atomic="true"
        >
            <span x-text="waitingLabel"></span>
            <button
                type="button"
                class="min-h-8 rounded-sm px-2 py-1 underline underline-offset-2 hover:text-[#242424] focus:outline-none focus:ring-2 focus:ring-[#242424] focus:ring-offset-2"
                aria-label="Wachtende antwoorden opnieuw versturen"
                @click="retryWaiting()"
            >Opnieuw versturen</button>
        </div>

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

        @if ($instance->workshopOptions->isEmpty())
            <div class="flex min-h-0 flex-1 items-center justify-center px-6 py-10 text-center" role="status">
                <p class="max-w-xl text-[22px] font-semibold leading-snug text-[#242424] sm:text-[28px]">
                    Er zijn geen actieve workshops voor deze iPad. Vraag een medewerker om hulp.
                </p>
            </div>
        @else
            @php
                $workshopCount = $instance->workshopOptions->count();
                $workshopColumns = $workshopCount > 4 ? (int) ceil($workshopCount / 2) : max($workshopCount, 1);
            @endphp
            <fieldset class="grid min-h-0 flex-1" style="grid-template-columns: repeat({{ $workshopColumns }}, minmax(0, 1fr));">
                <legend class="sr-only">Workshop</legend>
                @foreach ($instance->workshopOptions as $workshop)
                    <label class="flex cursor-pointer touch-manipulation flex-col items-center justify-center gap-3 border-b border-[#8d8d8d] px-3 py-4 text-center text-[18px] leading-normal text-[#242424] {{ $loop->first ? '' : 'border-l' }}" :class="workshopId === '{{ $workshop->id }}' ? 'bg-[#cfe0de] font-semibold ring-2 ring-inset ring-[#242424]' : 'bg-white font-normal'">
                        <input
                            type="radio"
                            name="workshop_option_id"
                            value="{{ $workshop->id }}"
                            class="sr-only"
                            @checked($selectedWorkshopId === (string) $workshop->id)
                            @change="chooseWorkshop($event.target.value)"
                            :checked="workshopId === '{{ $workshop->id }}'"
                        >
                        <span class="break-words px-1">{{ $workshop->text }}</span>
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
            >
                @foreach ($instanceAnswers as $option)
                    @include('kiosk.partials.rating-button', [
                        'text' => $option->text,
                        'color' => $colorFor($option->text, $loop->index, $instanceAnswers->count()),
                        'first' => $loop->first,
                    ])
                @endforeach
            </div>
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

    <div
        x-cloak
        x-show="sending"
        role="status"
        aria-live="polite"
        class="fixed inset-0 z-40 flex items-center justify-center bg-[#00000066]"
    >
        <p class="bg-white px-6 py-4 text-center text-[22px] font-semibold text-[#242424]" x-text="sendingLabel">Bezig met versturen…</p>
    </div>
</body>
</html>
