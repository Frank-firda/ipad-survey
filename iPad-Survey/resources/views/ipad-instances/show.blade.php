<x-app-layout>
    <x-admin-topbar :crumbs="[
        ['label' => 'Dashboard', 'href' => route('ipad-instances.index')],
        ['label' => $ipadInstance->name],
    ]" />

    <div class="px-4 pb-8 pt-[30px] sm:px-6 lg:px-[68px]" x-data="{ confirmDelete: false }">
        @if (session('status'))
            <div role="status" class="alert-success mb-5">{{ session('status') }}</div>
        @endif
        @if (session('error'))
            <div role="alert" class="alert-error mb-5">{{ session('error') }}</div>
        @endif

        <x-page-heading :title="$ipadInstance->name" :description="$ipadInstance->description">
            <x-slot name="actions">
                <div class="flex flex-wrap items-center justify-end gap-2">
                    <a href="{{ route('responses.export', ['instance' => $ipadInstance->id]) }}" class="btn-primary" aria-label="Exporteer naar Excel">
                        Exporteer naar Excel
                    </a>
                    <a href="{{ route('ipad-instances.index') }}" class="btn-secondary gap-[7px] px-3 text-[12px]">
                        <svg class="h-[15px] w-[15px]" viewBox="0 0 16 16" fill="none" aria-hidden="true"><path d="M10 3.5 5.5 8 10 12.5" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round"/></svg>
                        Terug naar overzicht
                    </a>
                </div>
            </x-slot>
        </x-page-heading>

        <div class="mb-5">
            <x-instance-status :active="$ipadInstance->is_active" />
        </div>

        <section class="panel flex flex-col gap-5 px-[23px] py-5">
            <div>
                <p class="text-[11px] font-semibold leading-4 text-firda-muted">Geselecteerde workshops</p>
                @forelse ($ipadInstance->workshopOptions as $workshop)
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
                    <p class="font-mono text-[24px] font-semibold leading-[31px] tracking-[1.2px] text-firda-ink">{{ $ipadInstance->pairing_code }}</p>
                </div>
                <x-copy-button :text="$ipadInstance->pairing_code" />
            </div>
        </section>

        <section class="mt-5 grid gap-4 sm:grid-cols-2">
            <div class="panel p-5">
                <p class="text-[11px] font-semibold text-firda-muted">Verzamelde antwoorden</p>
                <p class="mt-1 font-serif text-[32px] leading-none text-firda-ink">{{ $ipadInstance->responses_count }}</p>
            </div>
            <div class="panel p-5">
                <p class="text-[11px] font-semibold text-firda-muted">Laatste antwoord</p>
                <p class="mt-1 text-[15px] font-semibold text-firda-ink">{{ $ipadInstance->responses->first()?->created_at?->format('d-m-Y H:i') ?? 'Nog geen antwoorden ontvangen' }}</p>
            </div>
        </section>

        <section class="panel mt-5">
            <div class="flex flex-wrap items-center justify-between gap-3 bg-firda-line px-5 py-3.5">
                <h2 class="text-[12px] font-semibold text-firda-muted">Recente antwoorden</h2>
                <a href="{{ route('responses.index', ['instance' => $ipadInstance->id]) }}" class="text-[12px] font-semibold text-firda-primary underline underline-offset-2">Alle antwoorden bekijken</a>
            </div>
            @forelse ($ipadInstance->responses as $response)
                <div class="grid gap-2 border-t border-firda-line px-5 py-3 text-[13px] last:border-b-0 sm:grid-cols-3">
                    <span class="text-firda-muted">{{ $response->created_at->format('d-m-Y H:i') }}</span>
                    <span class="font-medium text-firda-ink">{{ $response->workshopOption?->text ?? 'Geen workshop' }}</span>
                    <span class="font-medium text-firda-ink">{{ $response->answer_text }}</span>
                </div>
            @empty
                <p class="px-5 py-6 text-sm text-firda-muted">Er zijn nog geen antwoorden ontvangen.</p>
            @endforelse
        </section>

        <div class="mt-5 flex flex-wrap items-center justify-end gap-2">
            @include('ipad-instances.partials.toggle-form', ['instance' => $ipadInstance])
            <button type="button" class="btn-danger" @click="confirmDelete = true">Verwijderen</button>
            <a href="{{ route('ipad-instances.edit', $ipadInstance) }}" class="btn-primary">Instantie aanpassen</a>
        </div>

        <div x-cloak x-show="confirmDelete" class="fixed inset-0 z-50 flex items-center justify-center bg-firda-sidebar/55 p-4" @keydown.escape.window="confirmDelete = false" @click.self="confirmDelete = false">
            <section role="dialog" aria-modal="true" aria-labelledby="delete-instance-title" class="w-full max-w-[492px] border border-firda-line bg-white">
                <form method="POST" action="{{ route('ipad-instances.destroy', $ipadInstance) }}">
                    @csrf
                    @method('DELETE')
                    <div class="flex flex-col gap-4 px-6 py-[23px]">
                        <h2 id="delete-instance-title" class="font-serif text-[27px] font-normal leading-[31px] tracking-[-0.55px] text-firda-ink">iPad-instantie verwijderen?</h2>
                        <p class="text-[14px] font-light leading-[21px] text-firda-muted">
                            Weet je zeker dat je <strong class="font-semibold text-firda-ink">{{ $ipadInstance->name }}</strong> permanent wilt verwijderen? Dit kan niet ongedaan worden gemaakt. Een instantie met antwoorden kan niet worden verwijderd.
                        </p>
                    </div>
                    <footer class="flex justify-end gap-[9px] border-t border-firda-line bg-firda-mist px-6 py-[15px]">
                        <button type="button" @click="confirmDelete = false" class="btn-secondary">Annuleren</button>
                        <button type="submit" class="btn-danger">Verwijderen</button>
                    </footer>
                </form>
            </section>
        </div>
    </div>
</x-app-layout>
