<x-app-layout>
    <x-admin-topbar :crumbs="[['label' => 'Dashboard']]" />

    <div class="px-4 pb-6 pt-[30px] sm:px-6 lg:px-[68px]">
        <x-page-heading
            title="Dashboard"
            description="Overzicht van iPad-kiosken en de workshops die eraan zijn gekoppeld."
        >
            <x-slot name="actions">
                <a href="{{ route('ipad-instances.create') }}" class="btn-primary">Nieuwe iPad-instantie</a>
            </x-slot>
        </x-page-heading>

        <section class="panel">
            <div class="hidden grid-cols-[minmax(0,1fr)_minmax(180px,1fr)_128px] gap-[18px] bg-firda-line px-5 py-3.5 text-[12px] font-semibold leading-[18px] text-firda-muted sm:grid">
                <span>Naam van de instantie</span>
                <span>Gekoppelde workshops</span>
                <span class="sr-only">Acties</span>
            </div>
            @forelse (\App\Models\IpadInstance::withCount('workshopOptions')->latest('created_at')->get() as $instance)
                <div class="grid grid-cols-1 items-center gap-3 border-t border-firda-line px-5 py-4 first:border-t-0 sm:grid-cols-[minmax(0,1fr)_minmax(180px,1fr)_128px] sm:gap-[18px] sm:first:border-t">
                    <p class="text-[14px] font-semibold leading-5 text-firda-ink sm:-mx-5 sm:-my-4 sm:bg-firda-mist sm:px-5 sm:py-4">{{ $instance->name }}</p>
                    <p class="text-[13px] font-medium text-firda-muted">{{ $instance->workshop_options_count }} {{ \Illuminate\Support\Str::plural('workshop', $instance->workshop_options_count) }}</p>
                    <a href="{{ route('ipad-instances.show', $instance) }}" class="btn-secondary justify-self-start sm:justify-self-end">Bekijk instantie</a>
                </div>
            @empty
                <div class="px-5 py-10 text-center">
                    <p class="font-semibold text-firda-ink">Nog geen iPad-instanties</p>
                    <p class="mt-1 text-sm text-firda-muted">Maak een instantie aan om een iPad aan workshops te koppelen.</p>
                    <a href="{{ route('ipad-instances.create') }}" class="btn-primary mt-4">Nieuwe iPad-instantie</a>
                </div>
            @endforelse
        </section>
    </div>
</x-app-layout>
