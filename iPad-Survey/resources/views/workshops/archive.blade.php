<x-app-layout>
    <x-admin-topbar :crumbs="[
        ['label' => 'Dashboard', 'href' => route('ipad-instances.index')],
        ['label' => 'iPad-instanties', 'href' => route('ipad-instances.index')],
        ['label' => 'Workshoparchief'],
    ]" />

    <main class="px-4 pb-8 pt-[30px] sm:px-6 lg:px-[68px]">
        <x-page-heading
            title="Workshoparchief"
            description="Zet een workshop terug om deze weer beschikbaar te maken bij het aanmaken of bewerken van een iPad-instantie."
        >
            <x-slot name="actions">
                <a href="{{ $returnTo }}" class="btn-secondary gap-[7px] px-3 text-[12px]">
                    <svg class="h-[15px] w-[15px]" viewBox="0 0 16 16" fill="none" aria-hidden="true"><path d="M10 3.5 5.5 8 10 12.5" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round"/></svg>
                    Terug naar formulier
                </a>
            </x-slot>
        </x-page-heading>

        @if (session('status'))
            <div role="status" class="alert-success mb-4">{{ session('status') }}</div>
        @endif
        @if (session('error'))
            <div role="alert" class="alert-error mb-4">{{ session('error') }}</div>
        @endif

        <section class="panel">
            <div class="hidden grid-cols-[1.4fr_1fr_1fr_1fr] gap-3 bg-firda-line px-[18px] py-[13px] text-[13px] font-semibold leading-[18px] text-firda-primary sm:grid">
                <span>Workshop</span>
                <span>Gearchiveerd op</span>
                <span>Status</span>
                <span>Actie</span>
            </div>
            @forelse ($archivedWorkshops as $workshop)
                <div class="grid grid-cols-1 gap-2 border-t border-firda-line px-[18px] py-3 text-[13px] leading-[19px] sm:grid-cols-[1.4fr_1fr_1fr_1fr] sm:items-center sm:gap-3">
                    <span class="font-medium text-firda-ink">{{ $workshop->text }}</span>
                    <span class="text-firda-muted">{{ $workshop->archived_at?->format('d-m-Y') }}</span>
                    <span>
                        <span class="inline-flex items-center bg-firda-alert px-2 py-0.5 text-[11px] font-semibold leading-4 text-firda-danger">Gearchiveerd</span>
                    </span>
                    <span>
                        <form method="POST" action="{{ route('workshop-archive.restore') }}">
                            @csrf
                            <input type="hidden" name="name" value="{{ $workshop->text }}">
                            <input type="hidden" name="from" value="{{ request('from') }}">
                            <button type="submit" class="btn-secondary">Terugzetten</button>
                        </form>
                    </span>
                </div>
            @empty
                <p class="px-[18px] py-8 text-center text-sm text-firda-muted">Er zijn geen gearchiveerde workshops.</p>
            @endforelse
        </section>
    </main>
</x-app-layout>
