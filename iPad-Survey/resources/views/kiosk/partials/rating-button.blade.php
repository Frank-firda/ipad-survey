<button
    type="button"
    class="flex flex-1 cursor-pointer touch-manipulation flex-col items-center justify-center gap-3 px-4 text-center text-[22px] font-semibold leading-none text-[#242424] active:brightness-95 sm:text-[24px] {{ $first ? '' : 'border-l border-[#b8b8b8]' }}"
    style="background-color: {{ $color }}"
    @click="chooseRating(@js($text))"
    :aria-pressed="isRatingSelected(@js($text))"
    :class="isRatingSelected(@js($text)) ? 'relative z-10 brightness-95 ring-4 ring-inset ring-[#242424]' : ''"
>
    <span>{{ $text }}</span>
    <span class="grid size-[22px] place-items-center rounded-full border-[1.5px] border-[#242424]" aria-hidden="true">
        <span class="size-2.5 rounded-full bg-[#242424]" :class="isRatingSelected(@js($text)) ? 'opacity-100' : 'opacity-0'"></span>
    </span>
</button>
