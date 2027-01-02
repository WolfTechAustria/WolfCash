<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Gelöschte Produkte bleiben für alte Bestellungen und Berichte
 * gespeichert: order_items.product_id löscht per Kaskade, ein endgültig
 * gelöschtes Produkt nähme also seine Verkäufe mit.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        // Sonst wären gelöschte Produkte wieder in der Speisekarte
        DB::table('products')->whereNotNull('deleted_at')->update(['is_active' => false]);

        Schema::table('products', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });
    }
};
