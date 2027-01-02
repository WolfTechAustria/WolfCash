<div class="flex min-h-0 flex-1 flex-col" wire:poll.5s>
    <x-setup.step title="Geräte" text="Jedes Handy, Tablet und jeder Küchenmonitor muss einmal freigegeben werden." :skippable="$this->isOpen()">

        @if($paused)
            <p class="rounded-xl border border-line px-4 py-2.5 text-sm text-dim">Dein Verein ist gerade pausiert. Neue Geräte kannst du freigeben, sobald er kassiert.</p>
        @endif

        <div class="flex flex-col gap-5 sm:flex-row">
            @if($qr)
                <div class="shrink-0 self-start rounded-xl bg-white p-2">{!! $qr !!}</div>
            @endif
            <ol class="list-decimal space-y-2 pl-5 text-sm">
                @if($qr)
                    <li>WolfCash-App am Handy öffnen und diesen QR-Code scannen.</li>
                @else
                    <li>Für den QR-Code der App fehlt die Server-Identität, siehe <a href="{{ route('admin.devices') }}" class="text-accent hover:underline">Geräte</a>.</li>
                @endif
                <li>Ohne App: am Gerät im Browser <span class="break-all font-mono text-xs">{{ route('pos.index') }}</span> öffnen.</li>
                <li>Das Gerät erscheint hier von selbst. Den Code mit dem am Gerät vergleichen und <span class="font-medium">Freigeben</span>.</li>
            </ol>
        </div>

        @error('device')
            <p class="rounded-xl border border-occupied/40 bg-occupied-soft px-4 py-2.5 text-sm text-occupied">{{ $message }}</p>
        @enderror

        <div>
            <p class="mb-2 text-sm font-medium">Warten auf Freigabe</p>
            @forelse($pending as $device)
                <div wire:key="pending-{{ $device->id }}" class="mb-2 flex flex-wrap items-center gap-3 rounded-xl border border-accent/40 px-4 py-2.5 text-sm">
                    <span class="flex-1">
                        <span class="font-medium">{{ $device->name }}</span>
                        <span class="ml-1 rounded-full bg-surface-2 px-2 py-0.5 font-mono text-xs text-dim" title="Geräte-Code">{{ strtoupper(substr($device->fingerprint, 0, 4)) }}</span>
                    </span>
                    <button type="button" wire:click="approve({{ $device->id }})" class="rounded-lg border border-accent/40 px-4 py-2 text-sm font-semibold text-accent transition hover:bg-accent/10 disabled:opacity-60">Freigeben</button>
                </div>
            @empty
                <p class="text-sm text-dim">Gerade wartet kein Gerät.</p>
            @endforelse
        </div>

        @if($approved->isNotEmpty())
            <p class="text-sm"><span class="font-medium">Freigegeben:</span> {{ $approved->pluck('name')->join(', ') }}</p>
        @endif
    </x-setup.step>
</div>
