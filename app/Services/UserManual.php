<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

/**
 * Liest die Anleitung aus docs/admin/ADMIN-ANLEITUNG.md und zerlegt sie in
 * Kapitel (##) und Abschnitte (###). Die Seite /admin/anleitung baut sich
 * bei jeder Änderung an der Markdown-Datei oder einem Screenshot automatisch
 * neu auf – neue Funktionen werden dokumentiert, indem man sie dort ergänzt.
 *
 * Mit einer Zeile <!-- seite: admin.orders --> verknüpft ein Abschnitt die
 * beschriebene Seite. Daraus entsteht ein "Seite öffnen"-Link, und der Test
 * prüft, dass jede Backoffice-Seite irgendwo in der Anleitung beschrieben ist.
 */
class UserManual
{
    public function markdownPath(): string
    {
        return base_path('docs/admin/ADMIN-ANLEITUNG.md');
    }

    public function imagePath(string $image): string
    {
        return base_path('docs/admin/screenshots/'.$image);
    }

    /**
     * @return array{
     *     title: string,
     *     notes: list<string>,
     *     chapters: list<array{
     *         id: string,
     *         title: string,
     *         html: string,
     *         text: string,
     *         routes: list<string>,
     *         sections: list<array{id: string, title: string, html: string, text: string, routes: list<string>}>
     *     }>
     * }
     */
    public function contents(): array
    {
        $path = $this->markdownPath();

        $imagesChangedAt = collect(glob($this->imagePath('*.png')) ?: [])
            ->map(fn (string $image) => filemtime($image))
            ->max();

        return Cache::remember(
            // Neu aufbauen, sobald sich das Markdown, ein Bild oder dieser Parser ändert.
            'user-manual:'.md5($path.filemtime($path).$imagesChangedAt.filemtime(__FILE__)),
            now()->addDay(),
            fn () => $this->parse((string) file_get_contents($path))
        );
    }

    /**
     * Alle Routennamen, die per <!-- seite: … --> in der Anleitung verknüpft sind.
     *
     * @return list<string>
     */
    public function linkedRoutes(?string $markdown = null): array
    {
        $markdown ??= (string) file_get_contents($this->markdownPath());

        preg_match_all('/<!--\s*seite:\s*([a-z0-9._-]+)\s*-->/i', $markdown, $matches);

        return array_values(array_unique($matches[1]));
    }

    /**
     * @return array{title: string, notes: list<string>, chapters: list<array<string, mixed>>}
     */
    public function parse(string $markdown): array
    {
        $markdown = str_replace("\r\n", "\n", $markdown);

        preg_match('/^# (.+)$/m', $markdown, $titleMatch);

        $parts = preg_split('/^## /m', $markdown);
        array_shift($parts);

        $notes = [];
        $chapters = [];
        $usedIds = [];

        foreach ($parts as $part) {
            [$heading, $body] = array_pad(explode("\n", $part, 2), 2, '');
            $heading = trim($heading);

            // Das Inhaltsverzeichnis im Markdown ersetzt die Seite durch ihr eigenes.
            if ($heading === 'Inhalt') {
                preg_match_all('/^> .+$/m', $body, $noteMatches);
                $notes = array_map(fn (string $note) => $this->render($note), $noteMatches[0]);

                continue;
            }

            $sectionParts = preg_split('/^### /m', $body);
            $introMarkdown = array_shift($sectionParts);

            $sections = [];

            foreach ($sectionParts as $sectionPart) {
                [$sectionHeading, $sectionBody] = array_pad(explode("\n", $sectionPart, 2), 2, '');
                $html = $this->render($sectionBody);

                $sections[] = [
                    'id' => $this->uniqueId($sectionHeading, $usedIds),
                    'title' => trim($sectionHeading),
                    'html' => $html,
                    'text' => $this->searchText($sectionHeading.' '.$html),
                    'routes' => $this->linkedRoutes($sectionBody),
                ];
            }

            $introHtml = $this->render($introMarkdown);

            $chapters[] = [
                'id' => $this->uniqueId($heading, $usedIds),
                'title' => $heading,
                'html' => $introHtml,
                'text' => $this->searchText($heading.' '.$introHtml),
                'routes' => $this->linkedRoutes($introMarkdown),
                'sections' => $sections,
            ];
        }

        return [
            'title' => trim($titleMatch[1] ?? 'Anleitung'),
            'notes' => $notes,
            'chapters' => $chapters,
        ];
    }

    /**
     * @param  array<string, true>  $usedIds
     */
    private function uniqueId(string $heading, array &$usedIds): string
    {
        $base = Str::slug($heading) ?: 'abschnitt';
        $id = $base;

        for ($suffix = 2; isset($usedIds[$id]); $suffix++) {
            $id = $base.'-'.$suffix;
        }

        $usedIds[$id] = true;

        return $id;
    }

    private function render(string $markdown): string
    {
        $markdown = preg_replace('/^-{3,}\s*$/m', '', $markdown);

        // Seiten-Verknüpfungen werden zu einem Link auf die beschriebene Seite.
        $markdown = preg_replace_callback(
            '/^<!--[ \t]*seite:[ \t]*([a-z0-9._-]+)[ \t]*-->[ \t]*$/mi',
            fn (array $match) => $this->linkable($match[1]) ? '[[seite:'.$match[1].']]' : '',
            $markdown
        );

        $html = Str::markdown($markdown, [
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
        ]);

        $html = preg_replace_callback(
            '/<p>\[\[seite:([a-z0-9._-]+)\]\]<\/p>/i',
            function (array $match): string {
                // Relativ, weil das gecachte HTML unabhängig von der aufrufenden Domain ist.
                $href = route($match[1], [], false);

                return '<p class="manual-page-link"><a href="'.e($href).'">Seite öffnen →</a></p>';
            },
            $html
        );

        // Screenshots als Abbildung mit Bildunterschrift, ausgeliefert über die geschützte Bild-Route.
        $html = preg_replace_callback(
            '/<p><img src="screenshots\/([A-Za-z0-9._-]+)" alt="([^"]*)" \/><\/p>/',
            function (array $match): string {
                $class = str_contains($match[1], 'mobil') ? 'manual-figure manual-figure-mobile' : 'manual-figure';
                $src = route('admin.manual.image', $match[1], false);

                // Version aus dem Bildinhalt, damit Browser ersetzte Screenshots neu laden.
                $imagePath = $this->imagePath($match[1]);

                if (is_file($imagePath)) {
                    $src .= '?v='.substr(md5_file($imagePath), 0, 8);
                }

                return '<figure class="'.$class.'"><img src="'.e($src).'" alt="'.$match[2].'" loading="lazy">'
                    .'<figcaption>'.$match[2].'</figcaption></figure>';
            },
            $html
        );

        // Platzhalter *[Abbildung folgt: …]* für noch fehlende Screenshots.
        $html = preg_replace(
            '/<p><em>\[Abbildung folgt: (.*?)\]<\/em><\/p>/',
            '<div class="manual-figure-placeholder">Abbildung folgt: $1</div>',
            $html
        );

        // Hinweise: "Achtung"/"Wichtig"/⚠️ als Warnung, alles andere als Tipp.
        return preg_replace_callback(
            '/<blockquote>(.*?)<\/blockquote>/s',
            function (array $match): string {
                $isWarning = preg_match('/Achtung|Wichtig|⚠️/u', $match[1]) === 1;

                return '<blockquote class="manual-note'.($isWarning ? ' manual-note-warning' : '').'">'.$match[1].'</blockquote>';
            },
            $html
        );
    }

    /**
     * Seiten, die ohne Parameter (z. B. eine Bestellnummer) aufrufbar sind.
     */
    private function linkable(string $routeName): bool
    {
        $route = Route::getRoutes()->getByName($routeName);

        return $route !== null && $route->parameterNames() === [];
    }

    /**
     * Backoffice- und Betriebsseiten, die die Anleitung beschreiben muss:
     * alle Livewire-Seiten ohne Parameter, außer der Anleitung selbst.
     *
     * @return list<string>
     */
    public function documentableRoutes(): array
    {
        return collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($route) => in_array('GET', $route->methods(), true)
                && $route->getName() !== null
                && $route->parameterNames() === []
                && str_starts_with((string) $route->getActionName(), 'App\\Livewire\\'))
            ->map(fn ($route) => $route->getName())
            ->reject(fn (string $name) => in_array($name, ['admin.manual', 'dashboard'], true))
            ->sort()
            ->values()
            ->all();
    }

    private function searchText(string $html): string
    {
        return Str::lower(trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($html)))));
    }
}
