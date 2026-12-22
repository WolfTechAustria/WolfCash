<?php

namespace App\Services\Rksv;

use App\Models\CashRegister;
use App\Models\RksvReceipt;

/**
 * Export des Datenerfassungsprotokolls im Format der RKSV
 * (DEP7: Belege-Gruppe mit Zertifikat und Belegen in JWS-Kompaktform).
 */
class DepExporter
{
    /**
     * @return array{Belege-Gruppe: array<int, array<string, mixed>>}
     */
    public function export(CashRegister $register): array
    {
        $receipts = [];

        RksvReceipt::query()
            ->where('cash_register_id', $register->id)
            ->orderBy('receipt_number')
            ->select(['id', 'jws'])
            ->lazy(500)
            ->each(function (RksvReceipt $receipt) use (&$receipts): void {
                $receipts[] = $receipt->jws;
            });

        return [
            'Belege-Gruppe' => [[
                'Signaturzertifikat' => (string) $register->certificate,
                'Zertifizierungsstellen' => array_values($register->certificate_chain ?? []),
                'Belege-kompakt' => $receipts,
            ]],
        ];
    }

    public function filename(CashRegister $register): string
    {
        return 'DEP-'.preg_replace('/[^A-Za-z0-9_-]/', '_', $register->register_id).'-'.now()->format('Y-m-d').'.json';
    }
}
