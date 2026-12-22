<?php

namespace App\Printing;

use App\Enums\PrintTextSize;

class RenderedPrint
{
    /**
     * @param array<int, string|PrintLine> $lines
     * @param array<int, string> $headerLines zentriert unter dem Titel
     */
    public function __construct(
        public readonly string $title,
        public readonly array $lines,
        public readonly bool $cutPaper = true,
        public readonly bool $openDrawer = false,
        public readonly array $headerLines = [],
    ) {
    }

    /**
     * Für Drucker, die den Bon später selbst abholen (CloudPRNT), wird
     * das Dokument gespeichert und erst beim Abholen in die Befehle des
     * Druckers übersetzt.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'title' => $this->title,
            'header_lines' => array_map('strval', $this->headerLines),
            'lines' => array_map(
                fn (string|PrintLine $line): array => $line instanceof PrintLine
                    ? [
                        'text' => $line->text,
                        'bold' => $line->bold,
                        'center' => $line->center,
                        'size' => $line->size->value,
                        'qr' => $line->qr,
                    ]
                    : ['text' => $line],
                $this->lines,
            ),
            'cut_paper' => $this->cutPaper,
            'open_drawer' => $this->openDrawer,
        ];
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            title: (string) ($data['title'] ?? ''),
            lines: array_map(
                fn (array $line): string|PrintLine => array_key_exists('bold', $line)
                    ? new PrintLine(
                        (string) $line['text'],
                        bold: (bool) $line['bold'],
                        center: (bool) ($line['center'] ?? false),
                        size: PrintTextSize::tryFrom((string) ($line['size'] ?? '')) ?? PrintTextSize::Normal,
                        qr: isset($line['qr']) ? (string) $line['qr'] : null,
                    )
                    : (string) $line['text'],
                $data['lines'] ?? [],
            ),
            cutPaper: (bool) ($data['cut_paper'] ?? true),
            openDrawer: (bool) ($data['open_drawer'] ?? false),
            headerLines: array_map('strval', $data['header_lines'] ?? []),
        );
    }
}
