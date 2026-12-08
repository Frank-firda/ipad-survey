<button {{ $attributes->merge(['type' => 'submit', 'class' => 'inline-flex h-[38px] items-center justify-center bg-firda-danger px-[13px] text-[13px] font-semibold text-white hover:bg-[#8f1c14] focus:outline-none focus:ring-2 focus:ring-firda-danger focus:ring-offset-2']) }}>
    {{ $slot }}
</button>
