<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Festbetrieb: Pfand, Rabatte, Helfer und Kassensturz.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->boolean('is_deposit')->default(false)->after('print_mode');
            $table->foreignId('deposit_product_id')->nullable()->after('is_deposit')
                ->constrained('products')->nullOnDelete();
        });

        Schema::table('order_items', function (Blueprint $table) {
            // Snapshot wie Preis: Pfandposition (Ausgabe oder Rückgabe)
            $table->boolean('is_deposit')->default(false)->after('price');
            $table->decimal('list_price', 10, 2)->nullable()->after('is_deposit');
            $table->unsignedTinyInteger('discount_percent')->nullable()->after('list_price');
            $table->string('discount_reason')->nullable()->after('discount_percent');
            $table->foreignId('discounted_by_device_id')->nullable()->after('discount_reason')
                ->constrained('devices')->nullOnDelete();
            $table->foreignId('discounted_by_user_id')->nullable()->after('discounted_by_device_id')
                ->constrained('users')->nullOnDelete();
            $table->timestamp('discounted_at')->nullable()->after('discounted_by_user_id');
        });

        Schema::create('helpers', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->foreignId('club_id')->nullable()->constrained()->nullOnDelete();
            $table->string('code')->unique();
            // amount = Guthaben in € pro Tag, items = Stück je Produktgruppe, unlimited
            $table->string('allowance_type')->default('amount');
            $table->decimal('daily_allowance', 10, 2)->nullable();
            $table->boolean('is_active')->default(true);
            $table->string('note')->nullable();
            $table->timestamps();
        });

        Schema::create('helper_allowances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('helper_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_group_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('quantity');
            $table->timestamps();

            $table->unique(['helper_id', 'product_group_id']);
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->foreignId('helper_id')->nullable()->after('user_id')
                ->constrained()->nullOnDelete();
        });

        Schema::create('cash_counts', function (Blueprint $table) {
            $table->id();
            $table->date('business_date');
            $table->foreignId('device_id')->nullable()->constrained()->nullOnDelete();
            // Kasse ohne Gerät (Admin über "Kasse öffnen")
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('holder_name');
            $table->foreignId('club_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('opening_float', 10, 2)->default(0);
            $table->timestamp('opened_at');
            $table->foreignId('opened_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('counted_at')->nullable();
            $table->foreignId('counted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->json('denominations')->nullable();
            $table->decimal('cash_sales', 10, 2)->nullable();
            $table->decimal('expected_amount', 10, 2)->nullable();
            $table->decimal('counted_amount', 10, 2)->nullable();
            $table->decimal('difference', 10, 2)->nullable();
            $table->string('note')->nullable();
            $table->timestamps();

            $table->index(['business_date', 'device_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cash_counts');

        Schema::table('payments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('helper_id');
        });

        Schema::dropIfExists('helper_allowances');
        Schema::dropIfExists('helpers');

        Schema::table('order_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('discounted_by_user_id');
            $table->dropConstrainedForeignId('discounted_by_device_id');
            $table->dropColumn(['is_deposit', 'list_price', 'discount_percent', 'discount_reason', 'discounted_at']);
        });

        Schema::table('products', function (Blueprint $table) {
            $table->dropConstrainedForeignId('deposit_product_id');
            $table->dropColumn('is_deposit');
        });
    }
};
