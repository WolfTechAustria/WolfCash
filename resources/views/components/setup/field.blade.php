@props(['label', 'name', 'hint' => null])

<div {{ $attributes->class('flex min-w-0 flex-col gap-1') }}>
    <label for="setup-{{ $name }}" class="text-xs font-medium text-dim">{{ $label }}</label>
    {{ $slot }}
    @if($hint)
        <span class="text-xs text-dim">{{ $hint }}</span>
    @endif
    @error($name)
        <span class="text-xs text-occupied">{{ $message }}</span>
    @enderror
</div>
