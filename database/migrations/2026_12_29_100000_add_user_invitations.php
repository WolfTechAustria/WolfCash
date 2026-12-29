<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Einladung per E-Mail: Benutzer ohne Passwort anlegen, die Person
 * vergibt es selbst. Eigene Token-Tabelle, weil der Link länger gilt
 * als der zum Zurücksetzen (config/auth.php → passwords.invitations).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Gesetzt, solange die Person noch kein Passwort vergeben hat
            $table->timestamp('invited_at')->nullable();
        });

        Schema::create('user_invitation_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_invitation_tokens');

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('invited_at');
        });
    }
};
