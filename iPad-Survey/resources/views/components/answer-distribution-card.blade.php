@props(['group'])

@php
    $cursor = 0;
    $stops = [];

    foreach ($group['slices'] as $slice) {
        if ($slice['percent'] <= 0) {
            continue;
        }

        $end = $cursor + $slice['percent'];
        $stops[] = $slice['color'].' '.$cursor.'% '.$end.'%';
        $cursor = $end;
    }

    $gradient = $group['total'] === 0 || $stops === []
        ? '#f2f5f3'
        : 'conic-gradient('.implode(', ', $stops).')';
@endphp

<article class="border border-firda-line bg-white">
    <header class="flex items-center gap-3 bg-firda-mist px-[18px] py-3.5 text-firda-primary">
        <h3 class="min-w-0 flex-1 text-[16px] font-semibold leading-[22px]">{{ $group['workshop'] }}</h3>
        <p class="shrink-0 text-[12px] font-semibold leading-[18px]">{{ $group['total'] }} {{ $group['total'] === 1 ? 'antwoord' : 'antwoorden' }}</p>
    </header>
    <div class="flex flex-col items-center gap-6 px-5 py-[18px] sm:flex-row sm:items-center sm:gap-8">
        <div class="grid h-[148px] w-full max-w-[220px] place-items-center bg-firda-mist sm:w-[180px] sm:shrink-0">
            <div
                class="size-28 rounded-full border border-firda-primary/20"
                style="background: {{ $gradient }}"
                role="img"
                aria-label="Verdeling van antwoorden voor {{ $group['workshop'] }}"
            ></div>
        </div>
        <div class="min-w-0 w-full flex-1">
            <div class="flex gap-2 py-1.5 text-[12px] font-semibold leading-[17px] text-firda-primary">
                <span class="flex-1">Antwoord</span>
                <span>Aantal · %</span>
            </div>
            <div class="h-px bg-firda-line"></div>
            @forelse ($group['slices'] as $slice)
                <div class="flex items-center gap-3 py-2">
                    <span class="size-3 shrink-0 border border-firda-primary" style="background-color: {{ $slice['color'] }}"></span>
                    <span class="min-w-0 flex-1 pr-3 text-[13px] leading-[18px] text-firda-ink">{{ $slice['label'] }}</span>
                    <span class="shrink-0 pl-2 text-[13px] font-semibold leading-[18px] text-firda-ink">{{ $slice['count'] }} · {{ $slice['percent'] }}%</span>
                </div>
                <div class="h-px bg-[#d8e3dc]"></div>
            @empty
                <p class="py-3 text-[13px] text-firda-muted">Er zijn nog geen antwoordopties voor deze workshop.</p>
            @endforelse
        </div>
    </div>
</article>
