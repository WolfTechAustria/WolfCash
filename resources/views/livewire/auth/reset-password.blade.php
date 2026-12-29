<div>
    <form wire:submit="resetPassword" class="flex flex-col gap-4">
        <div class="flex flex-col gap-1">
            <label for="email" class="text-xs font-medium text-dim">E-Mail</label>
            <input id="email" type="email" wire:model="email" class="rounded-lg border border-line bg-surface-2 px-3 py-2.5 text-sm placeholder:text-dim/60 focus:border-accent focus:outline-none">
            @error('email')
                <span class="text-xs text-occupied">{{ $message }}</span>
            @enderror
        </div>

        <div class="flex flex-col gap-1">
            <label for="password" class="text-xs font-medium text-dim">Neues Passwort</label>
            <input id="password" type="password" wire:model="password" autocomplete="new-password" autofocus class="rounded-lg border border-line bg-surface-2 px-3 py-2.5 text-sm placeholder:text-dim/60 focus:border-accent focus:outline-none">
            @error('password')
                <span class="text-xs text-occupied">{{ $message }}</span>
            @enderror
        </div>

        <div class="flex flex-col gap-1">
            <label for="password_confirmation" class="text-xs font-medium text-dim">Passwort wiederholen</label>
            <input id="password_confirmation" type="password" wire:model="password_confirmation" autocomplete="new-password" class="rounded-lg border border-line bg-surface-2 px-3 py-2.5 text-sm placeholder:text-dim/60 focus:border-accent focus:outline-none">
        </div>

        <button type="submit" wire:loading.attr="disabled" class="mt-2 rounded-lg bg-accent py-2.5 text-sm font-semibold text-accent-ink transition hover:bg-accent-strong disabled:opacity-50">
            Passwort speichern
        </button>

        @unless($invitation)
            <a href="{{ route('password.request') }}" class="text-center text-xs text-dim underline hover:text-accent">Neuen Link anfordern</a>
        @endunless
    </form>
</div>
