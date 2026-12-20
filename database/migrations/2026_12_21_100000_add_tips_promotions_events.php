<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Trinkgeld bei Kartenzahlung, Preisaktionen und Veranstaltungen.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('card_payments', function (Blueprint $table) {
            // In der Kassa eingegebenes Trinkgeld (zusätzlich zu amount abgebucht)
            $table->decimal('tip_amount', 10, 2)->default(0)->after('amount');
            // Trinkgeld-Auswahl am Terminal angeboten
            $table->boolean('terminal_tip')->default(false)->after('tip_amount');
        });

        Schema::table('payments', function (Blueprint $table) {
            // Trinkgeld zusätzlich zu amount: kein Umsatz, gehört dem Kellner
            $table->decimal('tip_amount', 10, 2)->default(0)->after('amount');
        });

        Schema::create('price_promotions', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->foreignId('club_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('is_active')->default(true);
            // ISO-Wochentage 1 = Montag … 7 = Sonntag
            $table->json('weekdays');
            $table->time('starts_time');
            $table->time('ends_time');
            $table->date('valid_from')->nullable();
            $table->date('valid_until')->nullable();
            // price = fester Aktionspreis, percent = Nachlass in %
            $table->string('type')->default('price');
            $table->decimal('value', 10, 2);
            $table->timestamps();
        });

        Schema::create('price_promotion_product', function (Blueprint $table) {
            $table->foreignId('price_promotion_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->primary(['price_promotion_id', 'product_id']);
        });

        Schema::create('price_promotion_category', function (Blueprint $table) {
            $table->foreignId('price_promotion_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_category_id')->constrained()->cascadeOnDelete();
            $table->primary(['price_promotion_id', 'product_category_id']);
        });

        foreach (['order_items' => 'price', 'self_order_items' => 'unit_price'] as $tableName => $after) {
            Schema::table($tableName, function (Blueprint $table) use ($after) {
                $table->decimal('regular_price', 10, 2)->nullable()->after($after);
                $table->foreignId('price_promotion_id')->nullable()->after('regular_price')
                    ->constrained()->nullOnDelete();
                $table->string('promotion_name')->nullable()->after('price_promotion_id');
            });
        }

        Schema::create('events', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->date('starts_on');
            $table->date('ends_on');
            $table->text('note')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('events');

        foreach (['order_items', 'self_order_items'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->dropConstrainedForeignId('price_promotion_id');
                $table->dropColumn(['regular_price', 'promotion_name']);
            });
        }

        Schema::dropIfExists('price_promotion_category');
        Schema::dropIfExists('price_promotion_product');
        Schema::dropIfExists('price_promotions');

        Schema::table('payments', fn (Blueprint $table) => $table->dropColumn('tip_amount'));
        Schema::table('card_payments', fn (Blueprint $table) => $table->dropColumn(['tip_amount', 'terminal_tip']));
    }
};
