@props([
    'text',
    'label' => 'Kopieer code',
])

<div
    x-data="{
        copied: false,
        failed: false,
        async copy() {
            this.failed = false;
            try {
                await navigator.clipboard.writeText(@js($text));
                this.copied = true;
                window.setTimeout(() => this.copied = false, 1800);
            } catch {
                this.failed = true;
                window.setTimeout(() => this.failed = false, 3000);
            }
        }
    }"
    class="relative"
>
    <button type="button" @click="copy()" class="btn-secondary gap-2 text-firda-primary">
        <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><rect x="8" y="8" width="12" height="12" stroke-width="1.7"/><path stroke-width="1.7" d="M16 8V5H6v10h3"/></svg>
        <span x-text="copied ? 'Gekopieerd' : @js($label)"></span>
    </button>
    <span x-cloak x-show="copied" role="status" class="alert-success absolute bottom-full right-0 z-10 mb-2 whitespace-nowrap shadow-sm">Koppelcode gekopieerd</span>
    <span x-cloak x-show="failed" role="alert" class="alert-error absolute bottom-full right-0 z-10 mb-2 whitespace-nowrap shadow-sm">Kopiëren niet gelukt</span>
</div>
