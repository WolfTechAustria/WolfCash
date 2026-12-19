@php($eur = fn ($value) => number_format((float) $value, 2, ',', '.').' €')
Tagesabschluss {{ $closing->business_date->format('d.m.Y') }} – {{ $businessName }}

Verrechenbarer Umsatz: {{ $eur($summary['payable_amount'] ?? $closing->payable_amount) }}
Bezahlt:               {{ $eur($summary['paid_amount'] ?? $closing->paid_amount) }}
  davon Bar:           {{ $eur($summary['cash_amount'] ?? $closing->cash_amount) }}
  davon Karte:         {{ $eur($summary['card_amount'] ?? $closing->card_amount) }}
Storniert:             {{ $eur($summary['cancelled_amount'] ?? $closing->cancelled_amount) }}
Bestellungen:          {{ $summary['orders_total'] ?? $closing->orders_total }}

Abschluss #{{ $closing->id }}, abgeschlossen am {{ $closing->closed_at->format('d.m.Y H:i') }}.
Alle Details stehen im angehängten PDF.

--
Gesendet von WolfCash
