<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Abholnummern: je Bonier-Vorgang an Tischen/Kassen mit eingeschalteter
 * Abholnummer eine fortlaufende Nummer pro Tag.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tables', function (Blueprint $table) {
            $table->boolean('pickup_numbers')->default(false)->after('is_stationary');
        });

        Schema::create('pickup_tickets', function (Blueprint $table) {
            $table->id();
            $table->date('business_date');
            $table->unsignedInteger('number');
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('table_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 20)->default('preparing');
            $table->timestamp('ready_at')->nullable();
            $table->timestamp('collected_at')->nullable();
            $table->timestamps();

            $table->unique(['business_date', 'number']);
            $table->index(['status', 'business_date']);
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->foreignId('pickup_ticket_id')->nullable()->after('order_id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('order_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('pickup_ticket_id');
        });

        Schema::dropIfExists('pickup_tickets');

        Schema::table('tables', function (Blueprint $table) {
            $table->dropColumn('pickup_numbers');
        });
    }
};
