@props(['crumbs' => []])

<header class="flex h-[62px] items-center justify-between border-b border-firda-line bg-white px-4 sm:px-6 lg:px-[68px]">
    <nav aria-label="Broodkruimelpad" class="flex min-w-0 items-center gap-[9px] text-[13px] leading-[19px]">
        @foreach ($crumbs as $crumb)
            @if (! $loop->first)
                <svg class="h-3 w-3 shrink-0 text-firda-stroke" viewBox="0 0 12 12" fill="none" aria-hidden="true">
                    <path d="M4.5 2.5 8 6 4.5 9.5" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
            @endif
            @if (! empty($crumb['href']) && ! $loop->last)
                <a href="{{ $crumb['href'] }}" class="truncate font-medium text-firda-primary underline decoration-firda-primary underline-offset-2 hover:text-firda-ink">{{ $crumb['label'] }}</a>
            @else
                <span @class(['truncate', 'font-semibold text-firda-ink' => $loop->last, 'font-medium text-firda-primary' => ! $loop->last])>{{ $crumb['label'] }}</span>
            @endif
        @endforeach
    </nav>
    <span class="ml-4 inline-flex h-[26px] shrink-0 items-center gap-1.5 bg-firda-mist px-2.5 text-[11px] font-semibold text-firda-primary">
        <svg class="h-[13px] w-[13px]" viewBox="0 0 16 16" fill="none" aria-hidden="true">
            <rect x="3.5" y="7" width="9" height="6.5" rx="1" stroke="currentColor" stroke-width="1.3"/>
            <path d="M5.5 7V5a2.5 2.5 0 0 1 5 0v2" stroke="currentColor" stroke-width="1.3" stroke-linecap="round"/>
        </svg>
        Beheeromgeving
    </span>
</header>
