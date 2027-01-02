@props(['model', 'label', 'text' => null, 'locked' => null])

<label {{ $attributes->class('flex items-start justify-between gap-4 rounded-xl bg-surface-2 p-3.5') }}>
    <span>
        <span class="block text-sm font-medium">{{ $label }}</span>
        @if($text)
            <span class="mt-0.5 block text-xs text-dim">{{ $text }}</span>
        @endif
        @if($locked)
            <span class="mt-1 block text-xs font-medium text-dim">Immer an: {{ $locked }}</span>
        @endif
    </span>
    <span class="relative inline-flex shrink-0 cursor-pointer items-center">
        <input type="checkbox" wire:model="{{ $model }}" class="peer sr-only" @disabled($locked)>
        <span class="h-7 w-12 rounded-full bg-line transition peer-checked:bg-accent peer-focus-visible:ring-2 peer-focus-visible:ring-accent/40 peer-disabled:opacity-60"></span>
        <span class="absolute left-1 top-1 h-5 w-5 rounded-full bg-white shadow transition peer-checked:translate-x-5"></span>
    </span>
</label>
