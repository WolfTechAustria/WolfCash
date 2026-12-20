@php($eur = fn ($value) => number_format((float) $value, 2, ',', '.').' €')
Tagesabschluss {{ $closing->business_date->format('d.m.Y') }} – {{ $businessName }}

Verrechenbarer Umsatz: {{ $eur($summary['payable_amount'] ?? $closing->payable_amount) }}
@if($clubMail)
Umsatz des Vereins:    {{ $eur($summary['paid_amount'] ?? 0) }}
Bar kassiert:          {{ $eur($summary['cash_amount'] ?? 0) }}
Karte kassiert:        {{ $eur($summary['card_amount'] ?? 0) }}
@else
Bezahlt:               {{ $eur($summary['paid_amount'] ?? $closing->paid_amount) }}
  davon Bar:           {{ $eur($summary['cash_amount'] ?? $closing->cash_amount) }}
  davon Karte:         {{ $eur($summary['card_amount'] ?? $closing->card_amount) }}
@endif
Storniert:             {{ $eur($summary['cancelled_amount'] ?? $closing->cancelled_amount) }}
Bestellungen:          {{ $summary['orders_total'] ?? $closing->orders_total }}

Abschluss #{{ $closing->id }}, abgeschlossen am {{ $closing->closed_at->format('d.m.Y H:i') }}.
Alle Details{{ $clubMail ? ' und die Verrechnung zwischen den Vereinen' : '' }} stehen im angehängten PDF.

--
Gesendet von WolfCash
