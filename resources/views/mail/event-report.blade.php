@php($eur = fn ($value) => number_format((float) $value, 2, ',', '.').' €')
Veranstaltung „{{ $event->name }}“ ({{ $event->periodLabel() }}) – {{ $businessName }}

Verrechenbarer Umsatz: {{ $eur($summary['payable_amount'] ?? 0) }}
@if($clubMail)
Umsatz des Vereins:    {{ $eur($summary['paid_amount'] ?? 0) }}
Bar kassiert:          {{ $eur($summary['cash_amount'] ?? 0) }}
Karte kassiert:        {{ $eur($summary['card_amount'] ?? 0) }}
@else
Bezahlt:               {{ $eur($summary['paid_amount'] ?? 0) }}
  davon Bar:           {{ $eur($summary['cash_amount'] ?? 0) }}
  davon Karte:         {{ $eur($summary['card_amount'] ?? 0) }}
@endif
Storniert:             {{ $eur($summary['cancelled_amount'] ?? 0) }}
Bestellungen:          {{ $summary['orders_total'] ?? 0 }}

Ausgewertet: {{ $closedDays }} abgeschlossene{{ $closedDays === 1 ? 'r' : '' }} Tag{{ $closedDays === 1 ? '' : 'e' }}.
@if($openDays > 0)
Achtung: {{ $openDays }} Tag{{ $openDays === 1 ? ' ist' : 'e sind' }} noch nicht abgeschlossen und fehlen in der Auswertung.
@endif
Alle Details{{ $clubMail ? ' und die Verrechnung zwischen den Vereinen' : '' }} stehen im angehängten PDF.

--
Gesendet von WolfCash
