@props(['method', 'label' => 'Mit Kamera scannen'])

{{-- QR-Code per Kamera lesen und an $wire.{method}(code) übergeben --}}
<div x-data="qrScanner($wire, @js($method))" {{ $attributes->merge(['class' => '']) }}>
    <button
        type="button"
        x-show="! active"
        x-on:click="start()"
        class="inline-flex items-center gap-2 rounded-lg border border-line px-3 py-2 text-sm font-medium text-fg transition hover:border-accent hover:text-accent"
    >
        <flux:icon.qr-code class="size-4" />
        {{ $label }}
    </button>

    <div x-show="active" style="display: none" class="mt-2">
        <div class="relative overflow-hidden rounded-xl border border-line bg-black">
            <video x-ref="video" class="aspect-square w-full object-cover" muted playsinline></video>
            <div class="pointer-events-none absolute inset-8 rounded-xl border-2 border-accent/80"></div>
        </div>
        <button
            type="button"
            x-on:click="stop()"
            class="mt-2 w-full rounded-lg border border-line py-2 text-sm font-medium text-dim"
        >
            Kamera schließen
        </button>
    </div>

    <p x-show="error" x-text="error" style="display: none" class="mt-2 text-xs text-occupied"></p>
</div>
