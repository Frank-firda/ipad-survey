<x-app-layout>
    <x-admin-topbar :crumbs="[
        ['label' => 'Dashboard', 'href' => route('dashboard')],
        ['label' => 'Antwoorden'],
    ]" />

    <div class="px-4 pb-6 pt-[30px] sm:px-6 lg:px-[68px]">
        <x-page-heading title="Antwoorden" description="Bekijk en filter de feedback van bezoekers.">
            <x-slot name="actions">
                <a href="{{ route('responses.export', request()->query()) }}" class="btn-primary">Exporteer naar Excel</a>
            </x-slot>
        </x-page-heading>

        <form method="GET" action="{{ route('responses.index') }}" class="panel mb-5 grid gap-3 p-4 sm:grid-cols-2 lg:grid-cols-4">
            <label class="text-xs font-semibold text-firda-muted">iPad-instantie
                <select name="instance" class="mt-1 h-10 w-full text-[13px] text-firda-ink">
                    <option value="">Alle instanties</option>
                    @foreach ($instances as $instance)
                        <option value="{{ $instance->id }}" @selected(($filters['instance'] ?? '') == $instance->id)>{{ $instance->name }}</option>
                    @endforeach
                </select>
            </label>
            <label class="text-xs font-semibold text-firda-muted">Vanaf datum en tijd
                <input type="datetime-local" name="from" value="{{ isset($filters['from']) ? \Illuminate\Support\Carbon::parse($filters['from'])->format('Y-m-d\TH:i') : '' }}" class="mt-1 h-10 w-full">
            </label>
            <label class="text-xs font-semibold text-firda-muted">Tot datum en tijd
                <input type="datetime-local" name="to" value="{{ isset($filters['to']) ? \Illuminate\Support\Carbon::parse($filters['to'])->format('Y-m-d\TH:i') : '' }}" class="mt-1 h-10 w-full">
            </label>
            <div class="flex items-end gap-2">
                <button class="btn-primary">Filteren</button>
                <a href="{{ route('responses.index') }}" class="btn-secondary">Wissen</a>
            </div>
        </form>

        <section class="panel">
            <div class="hidden grid-cols-[1.2fr_1.2fr_1fr_1fr] gap-4 bg-firda-line px-5 py-3.5 text-[12px] font-semibold text-firda-muted sm:grid">
                <span>Datum en tijd</span><span>iPad-instantie</span><span>Workshop</span><span>Antwoord</span>
            </div>
            @forelse ($responses as $response)
                <div class="grid gap-1 border-t border-firda-line px-5 py-3 text-[13px] sm:grid-cols-[1.2fr_1.2fr_1fr_1fr] sm:gap-4">
                    <span class="text-firda-muted">{{ $response->created_at->format('d-m-Y H:i') }}</span>
                    <span class="font-medium text-firda-ink">{{ $response->ipadInstance->name }}</span>
                    <span class="text-firda-muted">{{ $response->workshopOption?->text ?? '—' }}</span>
                    <span class="text-firda-ink">{{ $response->answer_text }}</span>
                </div>
            @empty
                <p class="px-5 py-8 text-center text-sm text-firda-muted">Geen antwoorden gevonden voor deze filters.</p>
            @endforelse
        </section>
        <div class="mt-4">{{ $responses->links() }}</div>
    </div>
</x-app-layout>
