<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /*
     * Kartenzahlungen laufen über SumUp statt Stripe:
     * - card_readers: gekoppelte Solo-Terminals (Cloud API), optional
     *   einem Kassengerät zugeordnet.
     * - card_payments: SumUp-Referenzen statt Stripe-PaymentIntent.
     *   foreign_transaction_id ist unsere eigene, eindeutige Referenz,
     *   über die der Server die Transaktion bei SumUp nachschlägt.
     */
    public function up(): void
    {
        Schema::create('card_readers', function (Blueprint $table) {
            $table->id();
            $table->string('sumup_reader_id')->unique();
            $table->string('name');
            $table->string('serial_number')->nullable();
            $table->string('model', 32)->nullable();

            $table->foreignId('device_id')
                ->nullable()
                ->unique()
                ->constrained()
                ->nullOnDelete();

            $table->timestamps();
        });

        /*
         * Offene Stripe-Kartenzahlungen sind nach dem Wechsel nicht
         * mehr abschließbar.
         */
        DB::table('card_payments')
            ->where('status', 'pending')
            ->update([
                'status' => 'canceled',
                'failure_message' => 'Wechsel von Stripe zu SumUp.',
            ]);

        Schema::table('card_payments', function (Blueprint $table) {
            $table->dropUnique(['stripe_payment_intent_id']);
            $table->dropColumn('stripe_payment_intent_id');
        });

        Schema::table('card_payments', function (Blueprint $table) {
            $table->string('channel', 32)->default('reader')->after('currency');

            $table->foreignId('card_reader_id')
                ->nullable()
                ->after('channel')
                ->constrained()
                ->nullOnDelete();

            $table->uuid('foreign_transaction_id')->nullable()->unique()->after('card_reader_id');
            $table->string('sumup_checkout_id')->nullable()->after('foreign_transaction_id');
            $table->string('sumup_client_transaction_id')->nullable()->index()->after('sumup_checkout_id');
            $table->string('sumup_transaction_id')->nullable()->after('sumup_client_transaction_id');
        });
    }

    public function down(): void
    {
        Schema::table('card_payments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('card_reader_id');
            $table->dropUnique(['foreign_transaction_id']);
            $table->dropIndex(['sumup_client_transaction_id']);
            $table->dropColumn([
                'channel',
                'foreign_transaction_id',
                'sumup_checkout_id',
                'sumup_client_transaction_id',
                'sumup_transaction_id',
            ]);
        });

        Schema::table('card_payments', function (Blueprint $table) {
            $table->string('stripe_payment_intent_id')->nullable()->unique();
        });

        Schema::dropIfExists('card_readers');
    }
};
