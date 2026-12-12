@props(['active'])

<span {{ $attributes->merge(['class' => $active
    ? 'inline-flex items-center bg-firda-mist px-2 py-0.5 text-[11px] font-semibold leading-4 text-firda-primary'
    : 'inline-flex items-center bg-firda-alert px-2 py-0.5 text-[11px] font-semibold leading-4 text-firda-danger']) }}>{{ $active ? 'Actief' : 'Inactief' }}</span>
