@php($single = \App\Models\Club::single())
@if($single)
    <div class="mb-4 rounded-xl border border-accent/40 bg-accent/10 px-4 py-2.5 text-sm">
        Eigene Veranstaltung von <strong>{{ $single->name }}</strong>: Alle Geräte, Terminals und Online-Zahlungen
        kassieren derzeit für diesen Verein. Die Zuordnung hier gilt wieder, sobald mehrere Vereine aktiv sind
        (<a href="{{ route('admin.clubs') }}" class="underline decoration-dotted hover:text-accent">Vereine</a>).
    </div>
@endif
