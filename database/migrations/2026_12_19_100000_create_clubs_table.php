<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /*
     * Mehrere Vereine auf einem System.
     *
     * Konvention: club_id = NULL bedeutet überall „Standardverein“. So
     * bleiben alle bestehenden Daten ohne Umschreiben dem Standardverein
     * zugeordnet; der Standardverein selbst ist fest (nicht löschbar,
     * nicht austauschbar).
     *
     * - product_categories.club_id: wem der Umsatz gehört
     * - order_items.club_id: Snapshot beim Bonieren
     * - devices / card_readers / tables / self_orders / card_payments /
     *   payments.club_id: wer das Geld einnimmt (SumUp-Konto, Kassenlade)
     * - sumup_credentials / sumup_connections.club_id: SumUp je Verein
     * - users.club_id: Vereins-Benutzer sehen nur ihren Verein
     * - product_groups.club_id: eigene Gruppe eines Vereins (NULL = gemeinsam)
     * - clubs.is_active: nur Artikel aktiver Vereine erscheinen an Kasse
     *   und Self Order; ist genau einer aktiv, kassiert auch nur er
     */
    private const COLUMNS = [
        'product_categories' => 'sort_order',
        'order_items' => 'product_id',
        'devices' => 'name',
        'card_readers' => 'device_id',
        'tables' => 'printer_id',
        'self_orders' => 'table_id',
        'card_payments' => 'card_reader_id',
        'payments' => 'payment_method',
        'sumup_connections' => 'merchant_code',
        'users' => 'role',
        'product_groups' => 'sort_order',
    ];

    public function up(): void
    {
        Schema::create('clubs', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('short_name', 30)->nullable();
            $table->string('color', 7)->nullable();
            $table->string('email')->nullable();
            $table->string('receipt_title')->nullable();
            $table->text('receipt_intro')->nullable();
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        $title = DB::table('settings')->where('key', 'receipt_title')->value('value');

        DB::table('clubs')->insert([
            'name' => trim((string) $title) !== '' ? mb_substr(trim((string) $title), 0, 120) : 'Mein Verein',
            'is_default' => true,
            'sort_order' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        foreach (self::COLUMNS as $tableName => $after) {
            Schema::table($tableName, function (Blueprint $table) use ($after) {
                $table->foreignId('club_id')
                    ->nullable()
                    ->after($after)
                    ->constrained('clubs')
                    ->nullOnDelete();
            });
        }

        // Ein Gerät kann je Verein ein Terminal haben (abwechselnde Veranstaltungen).
        Schema::table('card_readers', function (Blueprint $table) {
            $table->dropUnique(['device_id']);
            $table->unique(['device_id', 'club_id']);
        });

        Schema::table('sumup_credentials', function (Blueprint $table) {
            $table->dropUnique(['key']);
        });

        Schema::table('sumup_credentials', function (Blueprint $table) {
            $table->foreignId('club_id')
                ->nullable()
                ->after('id')
                ->constrained('clubs')
                ->cascadeOnDelete();

            $table->unique(['club_id', 'key']);
        });
    }

    public function down(): void
    {
        Schema::table('sumup_credentials', function (Blueprint $table) {
            $table->dropUnique(['club_id', 'key']);
            $table->dropConstrainedForeignId('club_id');
        });

        Schema::table('sumup_credentials', function (Blueprint $table) {
            $table->unique('key');
        });

        Schema::table('card_readers', function (Blueprint $table) {
            $table->dropUnique(['device_id', 'club_id']);
            $table->unique('device_id');
        });

        foreach (array_keys(self::COLUMNS) as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->dropConstrainedForeignId('club_id');
            });
        }

        Schema::dropIfExists('clubs');
    }
};
