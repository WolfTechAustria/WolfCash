{{-- Umschalter für Gesamt-Admins, siehe App\Livewire\Concerns\PicksMenuClub --}}
@if($this->menuClubs()->isNotEmpty())
    @php($menuClub = $this->menuClub())
    <div class="mb-5 rounded-2xl border border-line bg-surface px-4 py-3">
        <div class="flex flex-wrap items-center gap-2" role="group" aria-label="Speisekarte von">
            <span class="mr-1 text-xs font-semibold uppercase tracking-wide text-dim">Speisekarte von</span>
            @foreach(collect([null])->concat($this->menuClubs()) as $option)
                @php($current = $option?->id === $menuClub?->id)
                <button
                    type="button"
                    wire:key="menu-club-{{ $option?->id ?? 'all' }}"
                    wire:click="pickMenuClub({{ $option?->id ?? 'null' }})"
                    aria-pressed="{{ $current ? 'true' : 'false' }}"
                    @if($option) title="{{ $option->name }}" @endif
                    class="rounded-lg border px-3 py-1.5 text-sm font-semibold transition {{ $current ? 'border-accent bg-accent text-accent-ink' : 'border-line bg-surface hover:border-accent hover:text-accent' }}"
                >
                    {{ $option?->label() ?? 'Alle' }}
                </button>
            @endforeach
        </div>
        <p class="mt-2 text-xs text-dim">
            @if($menuClub && ! $menuClub->is_active)
                {{ $menuClub->name }} ist gerade pausiert. Die Artikel erscheinen an der Kasse, sobald der Verein kassiert.
            @elseif($menuClub)
                Neue Einträge gehören {{ $menuClub->name }}.
            @endif
            Gilt nur für deine Ansicht, die Kasse wird nicht umgeschaltet.
        </p>
    </div>
@endif
