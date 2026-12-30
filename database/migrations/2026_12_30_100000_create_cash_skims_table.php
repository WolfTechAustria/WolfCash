<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Abschöpfungen: Bargeld, das ein Kellner vor dem Kassensturz abgibt.
 * Gehört immer zum laufenden Zeitraum (cash_counts).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cash_skims', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cash_count_id')->constrained()->cascadeOnDelete();
            $table->decimal('amount', 10, 2);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cash_skims');
    }
};
