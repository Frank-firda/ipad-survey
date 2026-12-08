@props(['disabled' => false])

<input @disabled($disabled) {{ $attributes->merge(['class' => 'rounded-none border-firda-stroke shadow-none focus:border-firda-primary focus:ring-firda-primary']) }}>
