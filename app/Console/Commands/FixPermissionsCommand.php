<?php

namespace App\Console\Commands;

use FilesystemIterator;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Process;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * Schreibrechte für storage/ und bootstrap/cache/ wiederherstellen.
 *
 * wolfcash-deploy übergibt bei jedem Update alle Dateien dem
 * Deploy-Benutzer (chown deploy:www-data). PHP-FPM läuft als www-data
 * und darf dann nur schreiben, wo die Gruppe Schreibrecht hat – sonst
 * scheitern z. B. Logo-Upload oder Cache mit „Permission denied“.
 *
 * Läuft automatisch bei „php artisan optimize“ (Teil jedes Updates).
 */
class FixPermissionsCommand extends Command
{
    protected $signature = 'wolfcash:fix-permissions';

    protected $description = 'Schreibrechte für storage/ und bootstrap/cache/ (Gruppe www-data) wiederherstellen';

    private const WEB_USER = 'www-data';

    public function handle(): int
    {
        if (PHP_OS_FAMILY !== 'Linux' || ! function_exists('posix_geteuid')) {
            $this->line('Schreibrechte: nur auf Linux-Servern nötig, übersprungen.');

            return self::SUCCESS;
        }

        $roots = array_filter([storage_path(), base_path('bootstrap/cache')], 'is_dir');
        $uid = posix_geteuid();
        $changed = 0;
        $skipped = 0;

        foreach ($roots as $root) {
            $items = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
                RecursiveIteratorIterator::SELF_FIRST
            );

            foreach ([new SplFileInfo($root), ...$items] as $item) {
                /** @var SplFileInfo $item */
                if ($item->isLink()) {
                    continue;
                }

                // chmod darf nur der Besitzer (oder root)
                if ($uid !== 0 && $item->getOwner() !== $uid) {
                    $skipped++;

                    continue;
                }

                $perms = $item->getPerms() & 07777;
                // Gruppe lesen + schreiben; Ordner zusätzlich betretbar und
                // setgid, damit neue Dateien der Gruppe www-data gehören.
                $wanted = $item->isDir() ? $perms | 02070 : $perms | 0060;

                if ($wanted !== $perms && @chmod($item->getPathname(), $wanted)) {
                    $changed++;
                }
            }
        }

        $this->applyAcl($roots);

        $this->info("Schreibrechte geprüft: {$changed} angepasst".($skipped ? ", {$skipped} fremde Dateien übersprungen" : '').'.');

        return self::SUCCESS;
    }

    /**
     * Zusätzlich ACLs setzen (falls setfacl vorhanden): dann darf
     * www-data auch Dateien schreiben, die der Deploy-Benutzer später
     * mit Standardrechten (644) anlegt.
     */
    private function applyAcl(array $roots): void
    {
        if ($roots === [] || ! function_exists('posix_getpwnam') || posix_getpwnam(self::WEB_USER) === false) {
            return;
        }

        if (! Process::run(['sh', '-c', 'command -v setfacl'])->successful()) {
            return;
        }

        $rule = 'u:'.self::WEB_USER.':rwX';

        Process::run(['setfacl', '-R', '-m', $rule, ...$roots]);

        // Vorgabe für neue Dateien gilt nur für Ordner
        $dirs = Process::run(['find', ...$roots, '-type', 'd'])->output();
        $dirs = array_values(array_filter(explode("\n", trim($dirs))));

        foreach (array_chunk($dirs, 200) as $chunk) {
            Process::run(['setfacl', '-d', '-m', $rule, ...$chunk]);
        }
    }
}
