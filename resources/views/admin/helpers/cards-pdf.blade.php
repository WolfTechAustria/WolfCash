<!doctype html>
<html lang="de">
<head>
    <meta charset="utf-8">
    <title>Helferkarten</title>
    <style>
        @page { margin: 12mm 10mm; }
        body { font-family: DejaVu Sans, sans-serif; color: #1b1a17; margin: 0; }
        table.grid { border-collapse: separate; border-spacing: 6mm 5mm; margin: 0 auto; }
        td.card {
            width: 85.6mm;
            height: 54mm;
            border: 0.3mm dashed #b9b5ab;
            border-radius: 3mm;
            padding: 0;
            vertical-align: top;
        }
        .inner { padding: 4mm; }
        .label { font-size: 7pt; letter-spacing: 1px; text-transform: uppercase; color: #6b675e; }
        .name { font-size: 13pt; font-weight: bold; margin-top: 1mm; }
        .club { font-size: 8pt; color: #6b675e; margin-top: 0.5mm; }
        .allowance { font-size: 8pt; margin-top: 3mm; }
        .code { font-family: DejaVu Sans Mono, monospace; font-size: 6.5pt; color: #6b675e; margin-top: 2mm; }
        img.qr { width: 32mm; height: 32mm; }
    </style>
</head>
<body>
    <table class="grid">
        @foreach($cards->chunk(2) as $row)
            <tr>
                @foreach($row as $card)
                    <td class="card">
                        <table style="width: 100%; border-collapse: collapse;">
                            <tr>
                                <td style="vertical-align: top; padding: 4mm 0 0 4mm;">
                                    <div class="label">Helferkarte</div>
                                    <div class="name">{{ $card['name'] }}</div>
                                    @if($card['club'])
                                        <div class="club">{{ $card['club'] }}</div>
                                    @endif
                                    <div class="allowance">{{ $card['allowance'] }}</div>
                                    <div class="code">{{ $card['code'] }}</div>
                                </td>
                                <td style="width: 34mm; vertical-align: middle; padding: 4mm 3mm 0 0; text-align: right;">
                                    <img class="qr" src="{{ $card['qr'] }}" alt="">
                                </td>
                            </tr>
                        </table>
                    </td>
                @endforeach
                @if($row->count() < 2)
                    <td></td>
                @endif
            </tr>
        @endforeach
    </table>
</body>
</html>
