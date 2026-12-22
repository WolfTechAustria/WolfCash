<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * RKSV: Registrierkasse je Verein und Datenerfassungsprotokoll (DEP).
 * Die Belege werden nie geändert oder gelöscht (Aufbewahrung 7 Jahre).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cash_registers', function (Blueprint $table) {
            $table->id();
            // NULL = Standardverein
            $table->foreignId('club_id')->nullable()->constrained()->restrictOnDelete();
            // Kassenidentifikationsnummer (bei FinanzOnline registriert)
            $table->string('register_id', 40)->unique();
            $table->string('status', 20)->default('setup');
            $table->string('environment', 20)->default('production');
            $table->string('atrust_username', 100)->nullable();
            $table->text('atrust_password')->nullable();
            // AES-256-Schlüssel für den Umsatzzähler (verschlüsselt gespeichert)
            $table->text('aes_key');
            $table->text('certificate')->nullable();
            $table->json('certificate_chain')->nullable();
            $table->string('certificate_serial', 100)->nullable();
            $table->bigInteger('turnover_cents')->default(0);
            $table->unsignedInteger('last_receipt_number')->default(0);
            $table->text('last_jws')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamp('failed_since')->nullable();
            $table->text('last_error')->nullable();
            $table->timestamps();
        });

        Schema::create('rksv_receipts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cash_register_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('receipt_number');
            $table->string('type', 20);
            // Zahlung bleibt optional: das DEP überlebt jedes Löschen
            $table->foreignId('payment_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('storno_of_id')->nullable()->constrained('rksv_receipts')->nullOnDelete();
            $table->timestamp('signed_at');
            $table->decimal('amount_normal', 12, 2)->default(0);
            $table->decimal('amount_reduced_1', 12, 2)->default(0);
            $table->decimal('amount_reduced_2', 12, 2)->default(0);
            $table->decimal('amount_zero', 12, 2)->default(0);
            $table->decimal('amount_special', 12, 2)->default(0);
            $table->bigInteger('turnover_cents');
            $table->text('jws');
            $table->boolean('signature_failed')->default(false);
            // Start- und Jahresbeleg: mit der BMF-Belegcheck-App geprüft
            $table->timestamp('checked_at')->nullable();
            $table->timestamps();

            $table->unique(['cash_register_id', 'receipt_number']);
            $table->index(['cash_register_id', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rksv_receipts');
        Schema::dropIfExists('cash_registers');
    }
};
