<x-app-layout>
    <x-admin-topbar :crumbs="[
        ['label' => 'Overzicht'],
    ]" />

    <div class="px-4 pb-6 pt-[30px] sm:px-5 xl:px-10" x-data="{ pendingDelete: null }">
        @if (session('status'))
            <div role="status" class="alert-success mb-5">{{ session('status') }}</div>
        @endif
        @if (session('error'))
            <div role="alert" class="alert-error mb-5">{{ session('error') }}</div>
        @endif
        @error('status')
            <div role="alert" class="alert-error mb-5">{{ $message }}</div>
        @enderror

        <x-page-heading
            title="Overzicht"
            description="Overzicht van iPad-kiosken en de workshops die eraan zijn gekoppeld."
        >
            <x-slot name="actions">
                <a href="{{ route('ipad-instances.create') }}" class="btn-primary">Nieuwe iPad-instantie</a>
            </x-slot>
        </x-page-heading>

        @php
            $statusFilters = [
                'active' => 'Actief',
                'inactive' => 'Inactief',
                'all' => 'Alles',
            ];
        @endphp
        <nav aria-label="Filter op status" class="mb-4 inline-flex flex-wrap gap-px border border-firda-line bg-firda-line">
            @foreach ($statusFilters as $value => $label)
                <a
                    href="{{ route('ipad-instances.index', ['status' => $value]) }}"
                    @class([
                        'inline-flex h-[38px] items-center px-4 text-[13px] font-semibold focus:outline-none focus:ring-2 focus:ring-firda-primary focus:ring-offset-2',
                        'bg-firda-primary text-white' => $status === $value,
                        'bg-white text-firda-muted hover:bg-firda-mist hover:text-firda-ink' => $status !== $value,
                    ])
                    @if ($status === $value) aria-current="page" @endif
                >{{ $label }}</a>
            @endforeach
        </nav>

        <section class="panel xl:grid xl:grid-cols-[minmax(0,1.2fr)_minmax(9.5rem,0.7fr)_6rem_minmax(18rem,auto)] xl:gap-x-[18px]">
            <div class="hidden bg-firda-line text-[12px] font-semibold leading-[18px] text-firda-ink xl:col-span-4 xl:grid xl:grid-cols-subgrid xl:items-center">
                <span class="px-5 py-3.5">Naam van de instantie</span>
                <span class="py-3.5">Gekoppelde workshops</span>
                <span class="py-3.5">Status</span>
                <span class="sr-only">Acties</span>
            </div>
            @forelse ($instances as $instance)
                <div class="grid grid-cols-1 items-center gap-3 border-t border-firda-line px-5 py-4 first:border-t-0 xl:col-span-4 xl:grid xl:grid-cols-subgrid xl:items-stretch xl:gap-x-[18px] xl:px-0 xl:py-0 xl:first:border-t">
                    <div class="flex flex-col justify-center xl:bg-firda-mist xl:px-5 xl:py-4">
                        <a href="{{ route('ipad-instances.show', $instance) }}" class="text-[14px] font-semibold leading-5 text-firda-ink hover:underline">{{ $instance->name }}</a>
                        @if ($instance->description)
                            <p class="mt-1 text-[12px] leading-[17px] text-firda-muted">{{ $instance->description }}</p>
                        @endif
                    </div>
                    <span class="flex items-center text-[13px] font-medium leading-[19px] text-firda-muted xl:py-4">{{ $instance->workshop_options_count }} {{ \Illuminate\Support\Str::plural('workshop', $instance->workshop_options_count) }}</span>
                    <div class="flex items-center xl:py-4">
                        <x-instance-status :active="$instance->is_active" />
                    </div>
                    <div class="flex flex-wrap items-center gap-2 xl:justify-end xl:px-5 xl:py-4">
                        <a href="{{ route('ipad-instances.show', $instance) }}" class="btn-secondary">Bekijk instantie</a>
                        @include('ipad-instances.partials.toggle-form', ['instance' => $instance])
                        <form id="delete-ipad-instance-{{ $instance->id }}" method="POST" action="{{ route('ipad-instances.destroy', $instance) }}">
                            @csrf
                            @method('DELETE')
                        </form>
                        <button type="button" class="btn-danger" @click="pendingDelete = { id: {{ $instance->id }}, name: @js($instance->name) }">Verwijderen</button>
                    </div>
                </div>
            @empty
                <div class="px-5 py-10 text-center xl:col-span-4">
                    <p class="font-semibold text-firda-ink">
                        @if ($status === 'inactive')
                            Geen inactieve iPad-instanties
                        @elseif ($status === 'all')
                            Nog geen iPad-instanties
                        @else
                            Geen actieve iPad-instanties
                        @endif
                    </p>
                    <p class="mt-1 text-sm font-light text-firda-muted">Maak een instantie aan om een iPad aan workshops te koppelen.</p>
                    <a href="{{ route('ipad-instances.create') }}" class="btn-primary mt-4">Nieuwe iPad-instantie</a>
                </div>
            @endforelse
        </section>

        <div x-cloak x-show="pendingDelete" class="fixed inset-0 z-50 flex items-center justify-center bg-firda-sidebar/55 p-4" @keydown.escape.window="pendingDelete = null" @click.self="pendingDelete = null">
            <section role="dialog" aria-modal="true" aria-labelledby="delete-instance-title" class="w-full max-w-[492px] border border-firda-line bg-white">
                <div class="flex flex-col gap-4 px-6 py-[23px]">
                    <h2 id="delete-instance-title" class="font-serif text-[27px] font-normal leading-[31px] tracking-[-0.55px] text-firda-ink">iPad-instantie verwijderen?</h2>
                    <p class="text-[14px] font-light leading-[21px] text-firda-muted">
                        Weet je zeker dat je <strong class="font-semibold text-firda-ink" x-text="pendingDelete ? pendingDelete.name : ''"></strong> permanent wilt verwijderen? Dit kan niet ongedaan worden gemaakt. Een instantie met antwoorden kan niet worden verwijderd.
                    </p>
                </div>
                <footer class="flex justify-end gap-[9px] border-t border-firda-line bg-firda-mist px-6 py-[15px]">
                    <button type="button" @click="pendingDelete = null" class="btn-secondary">Annuleren</button>
                    <button type="submit" class="btn-danger" :form="pendingDelete ? 'delete-ipad-instance-' + pendingDelete.id : null">Verwijderen</button>
                </footer>
            </section>
        </div>
    </div>
</x-app-layout>
