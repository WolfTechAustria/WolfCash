<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Stellt die öffentliche Adresse der Kasse um (z. B. kassa-dev.… →
 * dreicash.…): schreibt APP_URL, SELF_ORDER_BASE_URL, VITE_REVERB_HOST
 * usw. in die .env (mit Sicherung) und listet auf, was danach von Hand
 * zu tun ist (Tisch-QR-Codes, Apps, Geräte, SumUp …).
 *
 * Den ganzen Wechsel inkl. frpc, nginx, Build und Dienste macht
 * deploy/change-domain.sh (als root), das diesen Befehl aufruft.
 */
class ChangeDomainCommand extends Command
{
    protected $signature = 'wolfcash:change-domain
        {domain? : Neue öffentliche Domain, z. B. dreicash.wolftech.cloud}
        {--scheme= : http oder https (Standard: wie bisher)}
        {--keep-old : Alte Domain bleibt parallel erreichbar (nur für die Hinweise)}
        {--from= : Bisherige Domain (nur mit --checklist)}
        {--no-checklist : Hinweise für die Handarbeit nicht ausgeben}
        {--checklist : Nur die Hinweise ausgeben, nichts ändern}';

    protected $description = 'Öffentliche Domain der Kasse in der .env umstellen';

    /*
     * Werden mitgezogen, wenn sie bisher auf die alte Adresse zeigten.
     */
    private const FOLLOWING_KEYS = ['MOBILE_WEB_URL', 'SUMUP_WEBHOOK_BASE_URL'];

    public function handle(): int
    {
        $env = $this->readEnv();
        $oldUrl = rtrim($this->value($env, 'APP_URL') ?? '', '/');
        $oldDomain = (string) parse_url($oldUrl, PHP_URL_HOST);

        if ($this->option('checklist')) {
            $this->checklist((string) ($this->option('from') ?: $oldDomain), $oldDomain, (bool) $this->option('keep-old'));

            return self::SUCCESS;
        }

        $domain = $this->normalizeDomain((string) $this->argument('domain'));

        if ($domain === null) {
            $this->error('Bitte eine gültige Domain angeben, z. B. dreicash.wolftech.cloud (ohne https://).');

            return self::FAILURE;
        }

        $scheme = $this->option('scheme')
            ?: (parse_url($oldUrl, PHP_URL_SCHEME) ?: 'https');

        if (! in_array($scheme, ['http', 'https'], true)) {
            $this->error('--scheme muss http oder https sein.');

            return self::FAILURE;
        }

        $port = parse_url($oldUrl, PHP_URL_PORT);
        $newUrl = $scheme.'://'.$domain.($port ? ':'.$port : '');

        $changes = [
            'APP_URL' => $newUrl,
            'SELF_ORDER_BASE_URL' => $newUrl,
            'VITE_REVERB_HOST' => $domain,
        ];

        if ($this->option('scheme')) {
            $changes['VITE_REVERB_SCHEME'] = $scheme;
            $changes['VITE_REVERB_PORT'] = (string) ($port ?: ($scheme === 'https' ? 443 : 80));
        }

        foreach (self::FOLLOWING_KEYS as $key) {
            $current = $this->value($env, $key);

            if ($current === null || $current === '') {
                continue;
            }

            if (rtrim($current, '/') === $oldUrl) {
                $changes[$key] = $newUrl;
            } else {
                $this->warn("{$key}={$current} zeigt nicht auf die alte Adresse – bleibt unverändert.");
            }
        }

        $changes = array_filter(
            $changes,
            fn (string $value, string $key) => $this->value($env, $key) !== $value,
            ARRAY_FILTER_USE_BOTH,
        );

        if ($changes === []) {
            $this->info("Die .env ist bereits auf {$newUrl} eingestellt.");
        } else {
            $backup = $this->environmentFile().'.bak-'.now()->format('Ymd-His');
            // Gleiche Rechte wie die .env (enthält Schlüssel und Passwörter).
            copy($this->environmentFile(), $backup);
            @chmod($backup, fileperms($this->environmentFile()) & 0777);

            foreach ($changes as $key => $value) {
                $env = $this->setValue($env, $key, $value);
            }

            file_put_contents($this->environmentFile(), $env);

            $this->info("Öffentliche Adresse: {$oldUrl} → {$newUrl}");
            foreach ($changes as $key => $value) {
                $this->line("  {$key}={$value}");
            }
            $this->line("  Sicherung: {$backup}");
            $this->newLine();
            $this->line('Wirksam erst nach Neubau und Cache: npm run build && php artisan optimize');
            $this->line('(erledigt deploy/change-domain.sh zusammen mit frpc, nginx und den Diensten).');
        }

        if (! $this->option('no-checklist')) {
            $this->checklist($oldDomain, $domain, (bool) $this->option('keep-old'));
        }

        return self::SUCCESS;
    }

    private function checklist(string $oldDomain, string $newDomain, bool $keepOld): void
    {
        $old = $oldDomain !== '' && $oldDomain !== $newDomain ? $oldDomain : null;

        $this->newLine();
        $this->info('Noch von Hand:');

        $items = [
            "DNS und zentraler FRP/nginx-Server: vHost und HTTPS-Zertifikat für {$newDomain} (entfällt bei Wildcard *.".Str::after($newDomain, '.').').',
            'Tisch-QR-Codes neu drucken: Admin → Tische → QR-Codes.'
                .($keepOld && $old ? " Die alten Aufsteller funktionieren, solange {$old} erreichbar bleibt." : ''),
            'Registrierte Apps: Einrichtungs-QR unter Admin → Geräte neu scannen (im WLAN finden sie die Kasse auch so).'
                .($keepOld && $old ? ' Bis dahin laufen sie über die alte Domain weiter.' : ''),
            "Kassen-Browser und Küchenmonitore, die über die öffentliche Domain laufen: unter {$newDomain} als neues Gerät im Admin freigeben, Benutzer melden sich neu an. Lokale IP und Kiosk-Bildschirm sind nicht betroffen.",
            "SumUp (falls verbunden): Weiterleitungs-URL im SumUp-Developer-Portal auf https://{$newDomain}/sumup/oauth/callback ändern.",
            'CloudPRNT-Drucker, die über die öffentliche Domain eingerichtet sind: Server-Adresse im Drucker-Webinterface ändern.',
        ];

        if ($keepOld && $old) {
            $items[] = "Alte Domain {$old} später abschalten: deploy/change-domain.sh {$newDomain} ohne --keep-old erneut ausführen.";
        }

        foreach ($items as $index => $item) {
            $this->line(sprintf('  %d. %s', $index + 1, $item));
        }
    }

    private function normalizeDomain(string $input): ?string
    {
        $domain = strtolower(trim($input));
        $domain = preg_replace('#^https?://#', '', $domain);
        $domain = rtrim((string) $domain, '/');

        $valid = preg_match(
            '/^(?=.{1,253}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/',
            $domain,
        );

        return $valid ? $domain : null;
    }

    private function environmentFile(): string
    {
        return $this->laravel->environmentFilePath();
    }

    private function readEnv(): string
    {
        return is_file($this->environmentFile())
            ? (string) file_get_contents($this->environmentFile())
            : '';
    }

    private function value(string $env, string $key): ?string
    {
        if (! preg_match('/^'.preg_quote($key, '/').'=(.*)$/m', $env, $match)) {
            return null;
        }

        return trim(trim($match[1]), '"\'');
    }

    private function setValue(string $env, string $key, string $value): string
    {
        $line = $key.'='.$value;
        $quoted = preg_quote($key, '/');

        // Erst eine aktive Zeile, sonst eine auskommentierte ersetzen.
        foreach (['/^'.$quoted.'=.*$/m', '/^#[ \t]*'.$quoted.'=.*$/m'] as $pattern) {
            if (preg_match($pattern, $env)) {
                return (string) preg_replace_callback($pattern, fn () => $line, $env, 1);
            }
        }

        return rtrim($env, "\n")."\n".$line."\n";
    }
}
