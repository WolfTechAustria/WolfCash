<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CashRegister;
use App\Models\RksvReceipt;
use App\Services\Rksv\DepExporter;
use Illuminate\Http\Response;

/**
 * DEP-Export und Belegansicht (zum Drucken, z. B. Jahresbeleg).
 */
class RksvController extends Controller
{
    public function dep(CashRegister $cashRegister, DepExporter $exporter): Response
    {
        abort_unless(auth()->user()?->canManageClub($cashRegister->club_id), 403);

        return response(
            json_encode($exporter->export($cashRegister), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            200,
            [
                'Content-Type' => 'application/json',
                'Content-Disposition' => 'attachment; filename="'.$exporter->filename($cashRegister).'"',
            ],
        );
    }

    public function receipt(RksvReceipt $receipt)
    {
        $receipt->loadMissing('cashRegister.club', 'stornoOf');

        abort_unless(auth()->user()?->canManageClub($receipt->cashRegister->club_id), 403);

        return view('admin.rksv.receipt', [
            'receipt' => $receipt,
            'register' => $receipt->cashRegister,
            'club' => \App\Models\Club::resolve($receipt->cashRegister->club_id),
        ]);
    }
}
