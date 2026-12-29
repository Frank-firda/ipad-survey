<section class="space-y-6">
    <header>
        <h2 class="text-lg font-medium text-firda-ink">
            Account verwijderen
        </h2>

        @if ($canDeleteAccount)
            <p class="mt-1 text-sm text-firda-muted">
                Als je account is verwijderd, verdwijnen alle gegevens definitief. Download eerst alles wat je wilt bewaren.
            </p>
        @else
            <p class="mt-1 text-sm text-firda-muted">
                De laatste beheerder kan het account niet verwijderen. Anders kan niemand meer bij het beheer.
            </p>
        @endif
    </header>

    @if ($canDeleteAccount)
        <x-danger-button
            x-data=""
            x-on:click.prevent="$dispatch('open-modal', 'confirm-user-deletion')"
        >Account verwijderen</x-danger-button>

        <x-modal name="confirm-user-deletion" :show="$errors->userDeletion->isNotEmpty()" focusable>
            <form method="post" action="{{ route('profile.destroy') }}" class="p-6">
                @csrf
                @method('delete')

                <h2 class="text-lg font-medium text-firda-ink">
                    Weet je zeker dat je je account wilt verwijderen?
                </h2>

                <p class="mt-1 text-sm text-firda-muted">
                    Als je account is verwijderd, verdwijnen alle gegevens definitief. Vul je wachtwoord in om te bevestigen dat je je account permanent wilt verwijderen.
                </p>

                <div class="mt-6">
                    <x-input-label for="password" value="Wachtwoord" class="sr-only" />

                    <x-text-input
                        id="password"
                        name="password"
                        type="password"
                        class="mt-1 block w-3/4"
                        placeholder="Wachtwoord"
                    />

                    <x-input-error :messages="$errors->userDeletion->get('password')" class="mt-2" />
                </div>

                <div class="mt-6 flex justify-end">
                    <x-secondary-button x-on:click="$dispatch('close')">
                        Annuleren
                    </x-secondary-button>

                    <x-danger-button class="ms-3">
                        Account verwijderen
                    </x-danger-button>
                </div>
            </form>
        </x-modal>
    @endif
</section>
