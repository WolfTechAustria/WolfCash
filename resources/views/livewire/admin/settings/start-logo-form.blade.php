<section class="rounded-2xl border border-line bg-surface p-5">

    <div class="mb-5">
        <h2 class="font-display text-lg font-semibold">Logo</h2>
        <p class="mt-1 text-sm text-dim">
            Logo des Vereins auf der Startseite, auf der zwischen
            Administrationsbereich und Bonieren gewählt wird, und auf der Anmeldeseite.
            PNG, JPG oder WebP, höchstens 2 MB. Am besten mit transparentem Hintergrund.
        </p>
    </div>

    @if(session('logoSaved'))
        <div class="mb-4 rounded-xl border border-free/40 bg-free-soft px-4 py-3 text-sm text-free">
            {{ session('logoSaved') }}
        </div>
    @endif

    <div class="flex flex-col gap-5 sm:flex-row sm:items-start">

        <div class="flex h-32 w-full shrink-0 items-center justify-center rounded-xl border border-dashed border-line bg-ink p-3 sm:w-48">
            @if($logo && ($preview = $this->previewUrl()))
                <img src="{{ $preview }}" alt="Vorschau des neuen Logos" class="max-h-full max-w-full object-contain">
            @elseif($logo)
                <span class="text-xs text-dim">Keine Vorschau</span>
            @elseif($logoUrl)
                <img src="{{ $logoUrl }}" alt="Aktuelles Logo" class="max-h-full max-w-full object-contain">
            @else
                <span class="text-xs text-dim">Kein Logo</span>
            @endif
        </div>

        <div class="flex flex-1 flex-col gap-3">
            <label class="text-sm font-medium" for="start-logo">Bilddatei</label>
            <input
                id="start-logo"
                type="file"
                accept="image/png,image/jpeg,image/webp"
                wire:model="logo"
                class="text-sm file:mr-3 file:rounded-lg file:border-0 file:bg-surface-2 file:px-3 file:py-2 file:text-sm file:font-medium file:text-fg"
            >
            <p wire:loading wire:target="logo" class="text-xs text-dim">Wird geladen …</p>
            @error('logo')
                <p class="text-sm text-occupied">{{ $message }}</p>
            @enderror

            <div class="flex flex-wrap gap-2">
                <button
                    type="button"
                    wire:click="saveLogo"
                    wire:loading.attr="disabled"
                    wire:target="logo,saveLogo"
                    class="rounded-xl bg-accent px-4 py-2 text-sm font-semibold text-accent-ink disabled:opacity-50"
                >
                    Logo hochladen
                </button>

                @if($logoUrl)
                    <button
                        type="button"
                        wire:click="removeLogo"
                        wire:confirm="Logo von der Startseite entfernen?"
                        class="rounded-xl border border-occupied/40 px-4 py-2 text-sm font-medium text-occupied"
                    >
                        Logo entfernen
                    </button>
                @endif
            </div>
        </div>

    </div>

</section>
