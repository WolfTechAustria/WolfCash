<div class="flex min-h-0 flex-1 flex-col">
    <x-setup.step title="Drucker" text="Bondrucker im Netzwerk suchen oder von Hand eintragen, danach jeden mit einem Testdruck prüfen." :skippable="$this->isOpen()">

        @if($printers->isNotEmpty())
            <ul class="divide-y divide-line rounded-xl border border-line">
                @foreach($printers as $printer)
                    <li wire:key="printer-{{ $printer->id }}" class="flex flex-wrap items-center gap-3 px-4 py-2.5 text-sm">
                        <span class="min-w-0 flex-1">
                            <span class="font-medium">{{ $printer->name }}</span>
                            <span class="block text-xs text-dim">
                                {{ $printer->isCloud() ? $printer->connectionLabel() : ($printer->ip_address ?: 'keine IP-Adresse') }}{{ $printer->is_active ? '' : ' · inaktiv' }}
                            </span>
                            @if($printer->isCloud())
                                <span class="mt-1 block text-xs text-dim">Im Drucker als Server-URL eintragen:</span>
                                <code class="block break-all text-xs">{{ $printer->cloudUrl() }}</code>
                            @endif
                        </span>
                        <button type="button" wire:click="test({{ $printer->id }})" wire:loading.attr="disabled" wire:target="test({{ $printer->id }})" class="rounded-lg border border-accent/40 px-4 py-2 text-sm font-semibold text-accent transition hover:bg-accent/10 disabled:opacity-60">Testdruck</button>
                    </li>
                @endforeach
            </ul>
        @endif

        @if($tested)
            <div class="rounded-xl border px-4 py-3 text-sm {{ $testArrived === false ? 'border-occupied/40 bg-occupied-soft' : ($testArrived ? 'border-free/40 bg-free-soft' : 'border-accent/40') }}" role="status">
                @if($testArrived)
                    <p class="font-medium text-free">{{ $tested->name }} druckt.</p>
                @elseif($testArrived === false)
                    <p class="font-medium text-occupied">{{ $testError !== '' ? $testError : $tested->name.' hat nicht gedruckt.' }}</p>
                    <ul class="mt-2 list-disc space-y-1 pl-5">
                        @if($tested->isCloud())
                            <li>Ist die Server-URL im Drucker eingetragen, und hat er Internet?</li>
                        @else
                            <li>Hängt der Drucker im selben Netz wie der Server?</li>
                            <li>Stimmt die IP-Adresse {{ $tested->ip_address }}? Sie steht auf dem Selbsttest-Ausdruck des Druckers.</li>
                        @endif
                        <li>Ist Papier eingelegt und der Deckel zu? Thermopapier druckt nur auf einer Seite.</li>
                        <li>Ändern oder löschen kannst du den Drucker unter <a href="{{ route('admin.printers') }}" class="text-accent hover:underline">Drucker</a>.</li>
                    </ul>
                @else
                    <p class="font-medium">Testdruck an {{ $tested->name }} gesendet. Kam der Bon heraus?</p>
                    <div class="mt-2 flex gap-2">
                        <button type="button" wire:click="$set('testArrived', true)" class="rounded-lg border border-free/40 px-4 py-1.5 text-sm font-medium text-free">Ja</button>
                        <button type="button" wire:click="$set('testArrived', false)" class="rounded-lg border border-occupied/40 px-4 py-1.5 text-sm font-medium text-occupied">Nein</button>
                    </div>
                @endif
            </div>
        @endif

        <form wire:submit="startScan" class="rounded-xl bg-surface-2/60 p-4">
            <p class="mb-2 text-sm font-medium">Im Netzwerk suchen</p>
            <div class="flex flex-wrap items-end gap-3">
                <x-setup.field label="IP-Bereich" name="scanCidr">
                    <input id="setup-scanCidr" type="text" wire:model="scanCidr" placeholder="192.168.1.0/24" class="w-48 rounded-lg border border-line bg-surface-2 px-3 py-2 text-sm placeholder:text-dim/60 focus:border-accent focus:outline-none">
                </x-setup.field>
                <button type="submit" wire:loading.attr="disabled" wire:target="startScan" class="rounded-lg border border-accent/40 px-4 py-2 text-sm font-semibold text-accent transition hover:bg-accent/10 disabled:opacity-60">Suchen</button>
            </div>
            @if($scan && ! $scan->isFinished())
                <p wire:poll.1500ms class="mt-3 text-sm text-dim">Suche läuft … {{ $scan->scanned_hosts }} / {{ $scan->total_hosts }}</p>
            @elseif($scan?->status === 'failed')
                <p class="mt-3 text-sm text-occupied">Suche fehlgeschlagen: {{ $scan->error_message }}</p>
            @elseif($scan)
                <ul class="mt-3 space-y-2">
                    @forelse($scan->results ?? [] as $result)
                        <li class="flex items-center justify-between gap-3 rounded-lg bg-surface px-3 py-2 text-sm">
                            {{ $result['ip'] }}
                            @if($printers->contains('ip_address', $result['ip']))
                                <span class="text-xs text-dim">Bereits angelegt</span>
                            @else
                                <button type="button" wire:click="useFound('{{ $result['ip'] }}')" class="text-sm font-medium text-accent hover:underline">Übernehmen</button>
                            @endif
                        </li>
                    @empty
                        <li class="text-sm text-dim">Keine Drucker gefunden.</li>
                    @endforelse
                </ul>
            @endif
        </form>

        <form wire:submit="add" class="rounded-xl bg-surface-2/60 p-4">
            <p class="mb-2 text-sm font-medium">Drucker anlegen</p>
            <div class="grid gap-3 sm:grid-cols-2">
                <x-setup.field label="Name" name="name">
                    <input id="setup-name" type="text" wire:model="name" placeholder="z. B. Schankdrucker" class="rounded-lg border border-line bg-surface-2 px-3 py-2 text-sm placeholder:text-dim/60 focus:border-accent focus:outline-none">
                </x-setup.field>
                <x-setup.field label="Anschluss" name="connection">
                    <select id="setup-connection" wire:model.live="connection" class="rounded-lg border border-line bg-surface-2 px-3 py-2 text-sm placeholder:text-dim/60 focus:border-accent focus:outline-none">
                        <option value="network">Netzwerk (IP-Adresse)</option>
                        <option value="cloudprnt">Star CloudPRNT</option>
                        <option value="epson_sdp">Epson Server Direct Print</option>
                    </select>
                </x-setup.field>
                @if($connection === 'network')
                    <x-setup.field label="IP-Adresse" name="ip">
                        <input id="setup-ip" type="text" wire:model="ip" placeholder="192.168.1.50" class="rounded-lg border border-line bg-surface-2 px-3 py-2 text-sm placeholder:text-dim/60 focus:border-accent focus:outline-none">
                    </x-setup.field>
                @endif
                <div class="flex items-end"><button type="submit" class="rounded-lg border border-accent/40 px-4 py-2 text-sm font-semibold text-accent transition hover:bg-accent/10 disabled:opacity-60">Anlegen</button></div>
            </div>
        </form>
    </x-setup.step>
</div>
