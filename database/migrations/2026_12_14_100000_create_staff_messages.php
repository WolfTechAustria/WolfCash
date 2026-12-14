<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Nachrichten aus der Adminoberfläche an die Kassen (Kellner) und
 * Arbeitsplatz-Monitore. Zugestellt als Popup in der offenen Kasse;
 * gelesen wird je Gerät (bzw. Benutzer ohne Gerät) bestätigt.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('staff_messages', function (Blueprint $table) {
            $table->id();
            $table->text('body');
            $table->string('audience', 20);
            $table->string('area', 20)->nullable();
            $table->foreignId('sent_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('created_at');
        });

        Schema::create('staff_message_devices', function (Blueprint $table) {
            $table->foreignId('staff_message_id')->constrained()->cascadeOnDelete();
            $table->foreignId('device_id')->constrained()->cascadeOnDelete();

            $table->primary(['staff_message_id', 'device_id']);
        });

        Schema::create('staff_message_reads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('staff_message_id')->constrained()->cascadeOnDelete();
            $table->foreignId('device_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->timestamp('read_at');

            $table->unique(['staff_message_id', 'device_id']);
            $table->unique(['staff_message_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_message_reads');
        Schema::dropIfExists('staff_message_devices');
        Schema::dropIfExists('staff_messages');
    }
};
