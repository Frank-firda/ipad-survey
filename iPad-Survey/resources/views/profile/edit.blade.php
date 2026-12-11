<x-app-layout>
    <x-admin-topbar :crumbs="[
        ['label' => 'Dashboard', 'href' => route('ipad-instances.index')],
        ['label' => 'Instellingen'],
    ]" />

    <div class="px-4 py-7 sm:px-6 lg:px-[68px]">
        <x-page-heading title="Instellingen" description="Beheer je accountgegevens, wachtwoord en toegang." />

        <div class="max-w-3xl space-y-6">
            <div class="panel p-5 sm:p-6">
                @include('profile.partials.update-profile-information-form')
            </div>

            <div class="panel p-5 sm:p-6">
                @include('profile.partials.update-password-form')
            </div>

            <div class="panel p-5 sm:p-6">
                @include('profile.partials.delete-user-form')
            </div>
        </div>
    </div>
</x-app-layout>
