<?php

namespace App\Services;

use App\Models\CloudPrintDocument;
use App\Models\Printer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Warteschlange für Drucker, die ihre Bons selbst abholen (Star CloudPRNT,
 * Epson Server Direct Print). Ablauf: queued → delivered → printed/failed.
 */
class CloudPrintQueue
{
    /*
     * Ein abgeholter Bon, dessen Druck nach dieser Zeit nicht bestätigt
     * wurde, gilt als fehlgeschlagen. Er wird nicht erneut gesendet, um
     * doppelte Bons zu vermeiden.
     */
    public const CONFIRM_TIMEOUT_MINUTES = 2;

    /**
     * Cloud-Drucker zum geheimen Token der Adresse, nur passend zur
     * Anschlussart des Endpunkts.
     */
    public function printerForToken(string $token, string $connectionType): ?Printer
    {
        return Printer::query()
            ->where('connection_type', $connectionType)
            ->where('cloud_token', $token)
            ->first();
    }

    /**
     * Merkt sich, dass der Drucker sich gemeldet hat.
     */
    public function recordContact(Printer $printer, ?string $status = null, ?string $deviceId = null): void
    {
        $printer->forceFill([
            'last_seen_at' => now(),
            'last_status' => $status !== null && $status !== ''
                ? Str::limit($status, 250, '')
                : $printer->last_status,
            'cloud_device_id' => $deviceId !== null && $deviceId !== ''
                ? Str::limit($deviceId, 250, '')
                : $printer->cloud_device_id,
        ])->save();

        $this->failUnconfirmed($printer);
    }

    /**
     * Nächster offener Bon in Reihenfolge. Bekommt beim ersten Anbieten
     * einen eigenen Job-Token, den der Drucker beim Abholen und Bestätigen
     * zurückschickt.
     */
    public function next(Printer $printer): ?CloudPrintDocument
    {
        if (! $printer->is_active) {
            return null;
        }

        return DB::transaction(function () use ($printer): ?CloudPrintDocument {
            $document = $printer->cloudDocuments()
                ->where('status', CloudPrintDocument::STATUS_QUEUED)
                ->orderBy('id')
                ->lockForUpdate()
                ->first();

            if ($document && ! $document->job_token) {
                $document->update(['job_token' => Str::random(32)]);
            }

            return $document;
        });
    }

    public function findByToken(Printer $printer, mixed $token): ?CloudPrintDocument
    {
        if (! is_string($token) || $token === '') {
            return null;
        }

        return $printer->cloudDocuments()
            ->where('job_token', $token)
            ->first();
    }

    /**
     * Ältester abgeholter, noch nicht bestätigter Bon – für Drucker, die
     * beim Bestätigen keinen Job-Token mitschicken.
     */
    public function oldestDelivered(Printer $printer): ?CloudPrintDocument
    {
        return $printer->cloudDocuments()
            ->where('status', CloudPrintDocument::STATUS_DELIVERED)
            ->orderBy('delivered_at')
            ->orderBy('id')
            ->first();
    }

    public function markDelivered(CloudPrintDocument $document, string $mediaType): void
    {
        $document->update([
            'status' => CloudPrintDocument::STATUS_DELIVERED,
            'media_type' => $mediaType,
            'delivered_at' => now(),
        ]);
    }

    /**
     * Ergebnis des Druckers. Nur offene Bons werden geändert, damit eine
     * doppelte Bestätigung nichts überschreibt.
     */
    public function markResult(CloudPrintDocument $document, bool $success, ?string $error = null): void
    {
        if (! $document->isOpen()) {
            return;
        }

        $document->update($success
            ? [
                'status' => CloudPrintDocument::STATUS_PRINTED,
                'printed_at' => now(),
                'error_message' => null,
            ]
            : [
                'status' => CloudPrintDocument::STATUS_FAILED,
                'error_message' => Str::limit($error ?: 'Der Drucker meldet einen Fehler.', 250, ''),
            ]);
    }

    private function failUnconfirmed(Printer $printer): void
    {
        $printer->cloudDocuments()
            ->where('status', CloudPrintDocument::STATUS_DELIVERED)
            ->where('delivered_at', '<', now()->subMinutes(self::CONFIRM_TIMEOUT_MINUTES))
            ->update([
                'status' => CloudPrintDocument::STATUS_FAILED,
                'error_message' => 'Der Drucker hat den Druck nicht bestätigt.',
                'updated_at' => now(),
            ]);
    }
}
