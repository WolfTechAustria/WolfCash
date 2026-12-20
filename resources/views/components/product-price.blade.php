@props(['price'])
{{-- Verkaufspreis im Produktraster, bei einer Preisaktion mit durchgestrichenem Normalpreis --}}
@if(! empty($price['regular_price']))
    <span class="flex flex-wrap items-baseline gap-x-1.5" title="{{ $price['promotion_name'] }}">
        <span class="font-display text-base font-semibold text-free">{{ number_format($price['price'], 2, ',', '.') }} €</span>
        <span class="text-xs text-dim line-through">{{ number_format($price['regular_price'], 2, ',', '.') }} €</span>
    </span>
@else
    <span class="font-display text-base font-semibold text-accent">{{ number_format($price['price'], 2, ',', '.') }} €</span>
@endif
