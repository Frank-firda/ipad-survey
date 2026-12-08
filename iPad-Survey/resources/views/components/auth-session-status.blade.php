@props(['status'])

@if ($status)
    <div {{ $attributes->merge(['class' => 'text-sm font-medium text-firda-primary']) }}>
        {{ $status }}
    </div>
@endif
