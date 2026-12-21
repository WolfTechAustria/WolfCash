<div>
    @if($status)
        <p class="mb-4 rounded-lg bg-free-soft px-3 py-2 text-sm text-free">{{ $status }}</p>
    @endif

    <form wire:submit="sendLink" class="flex flex-col gap-4">
        <p class="text-sm text-dim">Gib die E-Mail-Adresse deines Kontos ein. Du bekommst einen Link, mit dem du ein neues Passwort festlegst.</p>

        <div class="flex flex-col gap-1">
            <label for="email" class="text-xs font-medium text-dim">E-Mail</label>
            <input id="email" type="email" wire:model="email" placeholder="name@wolfcash.at" autofocus class="rounded-lg border border-line bg-surface-2 px-3 py-2.5 text-sm placeholder:text-dim/60 focus:border-accent focus:outline-none">
            @error('email')
                <span class="text-xs text-occupied">{{ $message }}</span>
            @enderror
        </div>

        <button type="submit" wire:loading.attr="disabled" class="mt-2 rounded-lg bg-accent py-2.5 text-sm font-semibold text-accent-ink transition hover:bg-accent-strong disabled:opacity-50">
            Link senden
        </button>

        <a href="{{ route('login') }}" class="text-center text-xs text-dim underline hover:text-accent">Zurück zur Anmeldung</a>
    </form>
</div>
