<?php

namespace App\Services\Accounting;

use App\Models\Club;
use App\Support\AccountingConfig;
use App\Support\TaxRate;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Schreibt die Buchungen als Importdatei für BMD NTCS oder DATEV.
 * Beide: Semikolon, Dezimalkomma, Windows-1252, Zeilenende CR/LF.
 */
class AccountingFile
{
    /*
     * BMD ordnet über die Spaltennamen zu. Führend ist das Haben-Konto
     * (Erlöse), weil BMD die Steuer nur dort herausrechnet: Betrag netto
     * und Steuer im Haben mit Minus, das Gegenkonto bucht BMD selbst.
     */
    private const BMD_COLUMNS = [
        'satzart', 'konto', 'gkonto', 'belegnr', 'belegdatum', 'buchdatum', 'buchsymbol', 'buchcode',
        'prozent', 'steuercode', 'betrag', 'steuer', 'text', 'extbelegnr', 'gegenbuchkz', 'verbuchkz',
    ];

    /** DATEV-Format Buchungsstapel, Formatversion 13 (125 Spalten) */
    private const DATEV_VERSION = 13;

    public static function filename(AccountingConfig $config, Club $club, CarbonInterface $from, CarbonInterface $to): string
    {
        // DATEV verlangt den Namensanfang EXTF_
        return ($config->format() === AccountingConfig::DATEV ? 'EXTF_Buchungsstapel_' : 'BMD_Buchungen_')
            .Str::slug($club->label(), '_').'_'.$from->format('Ymd').'_'.$to->format('Ymd').'.csv';
    }

    /**
     * Was vor dem Export noch fehlt.
     *
     * @param  list<array<string, mixed>>  $postings
     * @return list<string>
     */
    public static function problems(AccountingConfig $config, array $postings, CarbonInterface $from, CarbonInterface $to): array
    {
        $problems = [];

        $used = array_unique([...array_column($postings, 'account'), ...array_column($postings, 'contra')]);

        foreach ($used as $key) {
            if ($config->account($key) === '') {
                $problems[] = 'Konto fehlt: '.(AccountingConfig::ACCOUNTS[$key] ?? $key);
            }
        }

        if ($config->format() === AccountingConfig::DATEV) {
            if ($config->values['consultant'] === '' || $config->values['client'] === '') {
                $problems[] = 'Beraternummer und Mandantennummer fehlen.';
            }

            // Das Belegdatum enthält kein Jahr, es gilt das Wirtschaftsjahr der Datei
            if (! self::fiscalYearStart($config, $from)->equalTo(self::fiscalYearStart($config, $to))) {
                $problems[] = 'Der Zeitraum liegt in zwei Wirtschaftsjahren. Bitte je Wirtschaftsjahr exportieren.';
            }
        }

        return $problems;
    }

    /** @param  list<array<string, mixed>>  $postings */
    public static function render(AccountingConfig $config, array $postings, CarbonInterface $from, CarbonInterface $to): string
    {
        if ($problems = self::problems($config, $postings, $from, $to)) {
            throw new RuntimeException(implode(' ', $problems));
        }

        $lines = $config->format() === AccountingConfig::DATEV
            ? self::datev($config, $postings, $from, $to)
            : self::bmd($config, $postings);

        return mb_convert_encoding(implode("\r\n", $lines)."\r\n", 'Windows-1252', 'UTF-8');
    }

    /**
     * @param  list<array<string, mixed>>  $postings
     * @return list<string>
     */
    private static function bmd(AccountingConfig $config, array $postings): array
    {
        $lines = [implode(';', self::BMD_COLUMNS)];

        foreach ($postings as $posting) {
            $date = Carbon::parse($posting['date']);
            $taxed = $posting['rate'] !== null;

            $lines[] = implode(';', [
                0,
                $config->account($posting['contra']),
                $config->account($posting['account']),
                $posting['number'],
                $date->format('d.m.Y'),
                $date->format('d.m.Y'),
                self::text($config->values['symbol'], 4),
                2, // Haben; bei Rückzahlungen drehen sich nur die Vorzeichen
                $taxed ? str_replace('.', ',', TaxRate::key($posting['rate'])) : '',
                $config->taxCode($posting['rate']),
                self::amount(-$posting['net']),
                $taxed ? self::amount(-$posting['tax']) : '',
                self::text($posting['text'], 40),
                'K'.$date->format('Ymd'),
                'E',
                'A',
            ]);
        }

        return $lines;
    }

    /**
     * @param  list<array<string, mixed>>  $postings
     * @return list<string>
     */
    private static function datev(AccountingConfig $config, array $postings, CarbonInterface $from, CarbonInterface $to): array
    {
        $lines = [
            implode(';', [
                '"EXTF"', 700, 21, '"Buchungsstapel"', self::DATEV_VERSION, now()->format('YmdHisv'), '', '"WC"', '"WolfCash"', '""',
                $config->values['consultant'], $config->values['client'],
                self::fiscalYearStart($config, $from)->format('Ymd'), (int) $config->values['account_length'],
                $from->format('Ymd'), $to->format('Ymd'),
                '"Kassa '.$from->format('d.m.').'-'.$to->format('d.m.Y').'"', '""',
                1, 0,
                0, // nicht festschreiben: Der Steuerberater kann noch korrigieren
                '"EUR"', '', '""', '', '', '""', '', '', '""', '""',
            ]),
            implode(';', self::datevColumns()),
        ];

        foreach ($postings as $posting) {
            $row = array_fill(1, 125, '');
            $deposit = $posting['contra'] === 'deposit';
            $code = $deposit || ! $config->values['automatic_accounts'] ? $config->taxCode($posting['rate']) : '';

            $row[1] = self::amount(abs($posting['amount']));
            $row[2] = $posting['amount'] > 0 ? '"S"' : '"H"';
            $row[3] = '"EUR"';
            $row[7] = $config->account($posting['account']);
            $row[8] = $config->account($posting['contra']);
            $row[9] = '"'.($code === '' ? '' : str_pad($code, 4, '0', STR_PAD_LEFT)).'"';
            $row[10] = Carbon::parse($posting['date'])->format('dm');
            $row[11] = '"'.$posting['number'].'"';
            $row[14] = '"'.self::text($posting['text'], 60).'"';
            $row[114] = '0'; // leer hieße: festgeschrieben

            $lines[] = implode(';', $row);
        }

        return $lines;
    }

    private static function fiscalYearStart(AccountingConfig $config, CarbonInterface $date): Carbon
    {
        $start = Carbon::create($date->year, (int) $config->values['fiscal_month'], 1)->startOfDay();

        return $start->gt($date) ? $start->subYear() : $start;
    }

    private static function amount(float $amount): string
    {
        return number_format($amount, 2, ',', '');
    }

    /** Ohne Trennzeichen, Anführungszeichen und Zeilenumbrüche */
    private static function text(string $text, int $length): string
    {
        return trim(mb_substr(trim(preg_replace('/[\s;"\p{C}]+/u', ' ', $text) ?? ''), 0, $length));
    }

    /** @return list<string> Schreibweise wie in der DATEV-Beispieldatei */
    private static function datevColumns(): array
    {
        $pairs = function (string $type, string $content, int $count): array {
            $names = [];

            for ($i = 1; $i <= $count; $i++) {
                array_push($names, $type.$i, $content.$i);
            }

            return $names;
        };

        return [
            ...explode(';', 'Umsatz (ohne Soll/Haben-Kz);Soll/Haben-Kennzeichen;WKZ Umsatz;Kurs;Basis-Umsatz;WKZ Basis-Umsatz;Konto;Gegenkonto (ohne BU-Schlüssel);BU-Schlüssel;Belegdatum;Belegfeld 1;Belegfeld 2;Skonto;Buchungstext;Postensperre;Diverse Adressnummer;Geschäftspartnerbank;Sachverhalt;Zinssperre;Beleglink'),
            ...$pairs('Beleginfo - Art ', 'Beleginfo - Inhalt ', 8),
            ...explode(';', 'KOST1 - Kostenstelle;KOST2 - Kostenstelle;Kost-Menge;EU-Land u. UStID (Bestimmung);EU-Steuersatz (Bestimmung);Abw. Versteuerungsart;Sachverhalt L+L;Funktionsergänzung L+L;BU 49 Hauptfunktionstyp;BU 49 Hauptfunktionsnummer;BU 49 Funktionsergänzung'),
            ...$pairs('Zusatzinformation - Art ', 'Zusatzinformation- Inhalt ', 20),
            ...explode(';', 'Stück;Gewicht;Zahlweise;Forderungsart;Veranlagungsjahr;Zugeordnete Fälligkeit;Skontotyp;Auftragsnummer;Buchungstyp;USt-Schlüssel (Anzahlungen);EU-Land (Anzahlungen);Sachverhalt L+L (Anzahlungen);EU-Steuersatz (Anzahlungen);Erlöskonto (Anzahlungen);Herkunft-Kz;Buchungs GUID;KOST-Datum;SEPA-Mandatsreferenz;Skontosperre;Gesellschaftername;Beteiligtennummer;Identifikationsnummer;Zeichnernummer;Postensperre bis;Bezeichnung SoBil-Sachverhalt;Kennzeichen SoBil-Buchung;Festschreibung;Leistungsdatum;Datum Zuord. Steuerperiode;Fälligkeit;Generalumkehr (GU);Steuersatz;Land;Abrechnungsreferenz;BVV-Position;EU-Land u. UStID (Ursprung);EU-Steuersatz (Ursprung);Abw. Skontokonto'),
        ];
    }
}
