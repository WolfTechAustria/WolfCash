<?php

namespace App\Services;

/**
 * Liest das Änderungsprotokoll (CHANGELOG.md im Projektverzeichnis), das
 * deploy/release.sh bei jeder Version ergänzt. Da es mit dem Code
 * ausgeliefert wird, enthält es genau die installierte Version und alle
 * älteren.
 *
 * Format pro Version:
 *
 *   ## v2.4.1 (2026-12-18)
 *
 *   Kurzbeschreibung (eine oder mehrere Zeilen)
 *
 *   - einzelne Änderung
 *   - einzelne Änderung
 */
class Changelog
{
    public function __construct(private ?string $path = null) {}

    /**
     * Neueste Version zuerst.
     *
     * @return list<array{version: string, date: ?string, summary: string, changes: list<string>}>
     */
    public function entries(): array
    {
        $path = $this->path ?? base_path('CHANGELOG.md');

        if (! is_file($path) || ! is_readable($path)) {
            return [];
        }

        $entries = [];
        $current = null;

        foreach (preg_split('/\r?\n/', (string) file_get_contents($path)) as $line) {
            if (preg_match('/^##\s+(v\d+\.\d+\.\d+)\s*(?:\((\d{4}-\d{2}-\d{2})\))?\s*$/', $line, $match)) {
                if ($current !== null) {
                    $entries[] = $this->finish($current);
                }

                $current = ['version' => $match[1], 'date' => $match[2] ?? null, 'summary' => [], 'changes' => []];

                continue;
            }

            if ($current === null) {
                continue;
            }

            if (preg_match('/^\s*[-*]\s+(.+)$/', $line, $match)) {
                $current['changes'][] = trim($match[1]);
            } elseif (trim($line) !== '' && $current['changes'] === []) {
                $current['summary'][] = trim($line);
            }
        }

        if ($current !== null) {
            $entries[] = $this->finish($current);
        }

        return $entries;
    }

    /**
     * @param  array{version: string, date: ?string, summary: list<string>, changes: list<string>}  $entry
     * @return array{version: string, date: ?string, summary: string, changes: list<string>}
     */
    private function finish(array $entry): array
    {
        $summary = implode(' ', $entry['summary']);

        // Einzelne Änderung, die nur die Kurzbeschreibung wiederholt, weglassen.
        $changes = array_values(array_filter(
            $entry['changes'],
            fn (string $change) => $change !== $summary && ! preg_match('/^Release v\d+\.\d+\.\d+$/', $change),
        ));

        return [
            'version' => $entry['version'],
            'date' => $entry['date'] !== '' ? $entry['date'] : null,
            'summary' => $summary,
            'changes' => $changes,
        ];
    }
}
