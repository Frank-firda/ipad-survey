@props(['title', 'description' => null])

<div {{ $attributes->merge(['class' => 'mb-[23px] flex flex-wrap items-center justify-between gap-5']) }}>
    <div class="min-w-0 flex-1">
        <h1 class="font-serif text-[32px] font-normal leading-[40px] tracking-[-1.15px] text-firda-ink sm:text-[38px] sm:leading-[43px]">{{ $title }}</h1>
        @if ($description)
            <p class="mt-[5px] max-w-3xl text-[14px] font-light leading-[21px] text-firda-muted">{{ $description }}</p>
        @endif
    </div>
    @isset($actions)
        <div class="shrink-0">{{ $actions }}</div>
    @endisset
</div>
