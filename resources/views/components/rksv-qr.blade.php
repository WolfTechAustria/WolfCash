@props([
    'content',
    'size' => 160,
])

{{-- QR-Code als SVG (ohne Imagick), z. B. RKSV-Belegcode --}}
<div {{ $attributes->merge(['class' => 'inline-block bg-white p-1']) }}>
    {!! \F9WebLtd\QrCode\Facades\QrCode::format('svg')->size($size)->margin(0)->errorCorrection('L')->generate($content) !!}
</div>
