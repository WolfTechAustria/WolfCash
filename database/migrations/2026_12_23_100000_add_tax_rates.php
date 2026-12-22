<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Steuersätze (RKSV Phase A).
 *
 * - product_categories.tax_rate: NULL = noch nicht festgelegt (zählt 20 %)
 * - products.tax_rate: NULL = wie Kategorie
 * - order_items / self_order_items.tax_rate: Snapshot beim Bonieren
 *   (Altdaten NULL = 20 %)
 * - clubs: Umsatzsteuer ausweisen, UID, Anschrift (Belegkopf)
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['product_categories', 'products', 'order_items', 'self_order_items'] as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->decimal('tax_rate', 4, 2)->nullable();
            });
        }

        Schema::table('clubs', function (Blueprint $t) {
            $t->boolean('vat_liable')->default(false);
            $t->string('vat_id', 30)->nullable();
            $t->text('address')->nullable();
        });
    }

    public function down(): void
    {
        foreach (['product_categories', 'products', 'order_items', 'self_order_items'] as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->dropColumn('tax_rate');
            });
        }

        Schema::table('clubs', function (Blueprint $t) {
            $t->dropColumn(['vat_liable', 'vat_id', 'address']);
        });
    }
};
