<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /*
     * Tap to Pay am Handy (SumUp-SDK in der App):
     * - sumup_connections: per OAuth verbundenes SumUp-Konto. Der Server
     *   gibt freigegebenen Geräten daraus kurzlebige Zugriffstokens.
     * - card_payments.sumup_transaction_code: von der App gemeldeter
     *   Transaktionscode (nur Hinweis, geprüft wird bei SumUp).
     */
    public function up(): void
    {
        Schema::create('sumup_connections', function (Blueprint $table) {
            $table->id();
            $table->string('merchant_code', 32);
            $table->text('access_token');
            $table->text('refresh_token');
            $table->timestamp('access_token_expires_at');
            $table->string('scopes')->nullable();

            $table->foreignId('connected_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->timestamps();
        });

        Schema::table('card_payments', function (Blueprint $table) {
            $table->string('sumup_transaction_code', 64)->nullable()->after('sumup_transaction_id');
        });
    }

    public function down(): void
    {
        Schema::table('card_payments', function (Blueprint $table) {
            $table->dropColumn('sumup_transaction_code');
        });

        Schema::dropIfExists('sumup_connections');
    }
};
