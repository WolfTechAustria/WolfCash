<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Trainingsmodus je Gerät: Bestellungen und Zahlungen eines Geräts im
 * Training werden gekennzeichnet, zählen nirgends und werden beim
 * Tagesabschluss gelöscht.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('devices', function (Blueprint $table) {
            $table->boolean('training_mode')->default(false);
        });

        foreach (['orders', 'order_items', 'payments'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->boolean('is_training')->default(false)->index();
            });
        }
    }

    public function down(): void
    {
        foreach (['orders', 'order_items', 'payments'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropIndex(['is_training']);
                $table->dropColumn('is_training');
            });
        }

        Schema::table('devices', function (Blueprint $table) {
            $table->dropColumn('training_mode');
        });
    }
};
