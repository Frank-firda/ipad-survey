@php
    $links = [
        ['route' => 'dashboard', 'match' => 'dashboard', 'label' => 'Dashboard', 'icon' => 'grid'],
        ['route' => 'ipad-instances.index', 'match' => 'ipad-instances.*', 'label' => 'iPad-instanties', 'icon' => 'tablet'],
        ['route' => 'responses.index', 'match' => 'responses.index', 'label' => 'Antwoorden', 'icon' => 'chat'],
        ['route' => 'responses.export', 'match' => 'responses.export', 'label' => 'Exporteren', 'icon' => 'download'],
        ['route' => 'profile.edit', 'match' => 'profile.*', 'label' => 'Instellingen', 'icon' => 'gear'],
    ];
@endphp

<div class="sticky top-0 z-40 flex items-center justify-between border-b border-firda-line bg-white px-4 py-3 md:hidden">
    <a href="{{ route('dashboard') }}" class="flex items-center gap-2">
        <x-firda-mark />
        <span class="leading-tight">
            <span class="block text-[15px] font-semibold leading-5 text-firda-ink">iPad Survey</span>
            <span class="block text-[11px] font-medium text-firda-muted">Beheerportaal</span>
        </span>
    </a>
    <details class="relative">
        <summary class="btn-secondary h-9 cursor-pointer list-none px-3 [&::-webkit-details-marker]:hidden">Menu</summary>
        <div class="absolute right-0 z-50 mt-2 w-56 rounded-md border border-firda-line bg-white p-2 shadow-lg">
            @foreach ($links as $link)
                <a href="{{ route($link['route']) }}" class="block rounded-md px-3 py-2 text-sm {{ request()->routeIs($link['match']) ? 'bg-firda-sage font-semibold text-firda-ink' : 'text-firda-muted' }}">{{ $link['label'] }}</a>
            @endforeach
            <form method="POST" action="{{ route('logout') }}" class="mt-1 border-t border-firda-line pt-1">
                @csrf
                <button type="submit" class="block w-full rounded-md px-3 py-2 text-left text-sm text-firda-muted">Uitloggen</button>
            </form>
        </div>
    </details>
</div>

<nav class="fixed inset-y-0 left-0 z-40 hidden w-[72px] bg-firda-sidebar px-2 pb-5 pt-[26px] text-firda-nav md:flex lg:w-[232px] lg:px-4" aria-label="Hoofdnavigatie">
    <div class="flex h-full w-full flex-col">
        <div class="flex flex-col gap-[30px]">
            <a href="{{ route('dashboard') }}" class="flex items-center gap-2.5 pl-1 text-white lg:pl-[9px]">
                <span class="inline-flex h-9 w-9 overflow-hidden lg:w-[76px]"><x-firda-mark /></span>
                <span class="hidden leading-tight lg:block">
                    <span class="block text-[15px] font-semibold leading-5">iPad Survey</span>
                    <span class="block text-[11px] font-medium leading-[15px] text-firda-nav">Beheerportaal</span>
                </span>
            </a>

            <div class="flex flex-col gap-[5px]">
            <p class="hidden px-0 text-[10px] font-semibold uppercase leading-[17px] tracking-[1.3px] text-firda-nav lg:block">Werkruimte</p>
            <div class="space-y-0">
                @foreach ($links as $link)
                    @php $active = request()->routeIs($link['match']); @endphp
                    <a href="{{ route($link['route']) }}" title="{{ $link['label'] }}" class="flex h-11 items-center gap-[11px] border-b-[3px] pl-[11px] pr-3 text-[13px] leading-[18px] {{ $active ? 'border-firda-gold bg-firda-active font-semibold text-white' : 'border-transparent font-medium text-firda-nav hover:bg-white/5 hover:text-white' }}">
                        @switch($link['icon'])
                            @case('grid')
                                <svg class="h-[18px] w-[18px] shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-width="1.7" d="M4 4h6v6H4zM14 4h6v6h-6zM4 14h6v6H4zM14 14h6v6h-6z"/></svg>
                                @break
                            @case('tablet')
                                <svg class="h-[18px] w-[18px] shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><rect x="5" y="3" width="14" height="18" rx="2" stroke-width="1.7"/><path stroke-width="1.7" d="M10 18h4"/></svg>
                                @break
                            @case('chat')
                                <svg class="h-[18px] w-[18px] shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-width="1.7" d="M5 6.5A2.5 2.5 0 0 1 7.5 4h9A2.5 2.5 0 0 1 19 6.5v7A2.5 2.5 0 0 1 16.5 16H9l-4 3.5V6.5Z"/></svg>
                                @break
                            @case('download')
                                <svg class="h-[18px] w-[18px] shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.7" d="M12 3v12m0 0 4-4m-4 4-4-4M5 20h14"/></svg>
                                @break
                            @default
                                <svg class="h-[18px] w-[18px] shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="3" stroke-width="1.7"/><path stroke-linecap="round" stroke-width="1.7" d="M19 12a7 7 0 0 0-.1-1l2-1.6-2-3.4-2.4 1a7 7 0 0 0-1.7-1L14.5 3h-4l-.4 3a7 7 0 0 0-1.7 1l-2.4-1-2 3.4 2 1.6a7 7 0 0 0 0 2l-2 1.6 2 3.4 2.4-1a7 7 0 0 0 1.7 1l.4 3h4l.4-3a7 7 0 0 0 1.7-1l2.4 1 2-3.4-2-1.6c.1-.3.1-.7.1-1Z"/></svg>
                        @endswitch
                        <span class="hidden lg:block">{{ $link['label'] }}</span>
                    </a>
                @endforeach
            </div>
            </div>
        </div>

        <div class="mt-auto flex flex-col gap-3">
            <div class="h-px w-full bg-[#7e9e9b]"></div>
            <a href="{{ route('profile.edit') }}" class="flex items-center gap-2.5 pl-1" title="{{ Auth::user()->name }}">
                <span class="grid h-9 w-9 shrink-0 place-items-center rounded-full bg-firda-active text-firda-nav">
                    <svg class="h-[17px] w-[17px]" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="8" r="3" stroke-width="1.7"/><path stroke-linecap="round" stroke-width="1.7" d="M5 20c.7-4 3-6 7-6s6.3 2 7 6"/></svg>
                </span>
                <span class="hidden min-w-0 leading-tight lg:block">
                    <span class="block truncate text-[13px] font-semibold leading-[19px] text-white">{{ Auth::user()->name }}</span>
                    <span class="block text-[11px] font-normal leading-4 text-firda-nav">Administrator</span>
                </span>
            </a>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" title="Uitloggen" class="flex h-[34px] w-full items-center gap-2.5 pl-3 text-[13px] font-medium text-firda-nav hover:bg-white/5 hover:text-white">
                    <svg class="h-[17px] w-[17px] shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-width="1.7" d="M10 4H5v16h5m4-4 4-4-4-4m4 4H9"/></svg>
                    <span class="hidden lg:block">Uitloggen</span>
                </button>
            </form>
        </div>
    </div>
</nav>
