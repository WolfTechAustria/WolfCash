<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * CloudPRNT: Der Drucker vor Ort fragt selbst per HTTPS beim Server nach
 * neuen Bons. Damit braucht ein Server in der Cloud keinen Zugang ins
 * lokale Netz.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('printers', function (Blueprint $table) {
            $table->string('cloud_token', 64)->nullable()->unique()->after('port');
            $table->string('cloud_device_id')->nullable()->after('cloud_token');
            $table->timestamp('last_seen_at')->nullable()->after('cloud_device_id');
            $table->string('last_status')->nullable()->after('last_seen_at');
        });

        Schema::create('cloud_print_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('printer_id')->constrained()->cascadeOnDelete();
            $table->longText('payload');
            $table->string('status')->default('queued');
            $table->string('job_token', 64)->nullable()->unique();
            $table->string('media_type')->nullable();
            $table->string('error_message')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('printed_at')->nullable();
            $table->timestamps();

            $table->index(['printer_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cloud_print_documents');

        Schema::table('printers', function (Blueprint $table) {
            $table->dropUnique(['cloud_token']);
            $table->dropColumn(['cloud_token', 'cloud_device_id', 'last_seen_at', 'last_status']);
        });
    }
};
