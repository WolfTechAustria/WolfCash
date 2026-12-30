<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Geräte löschen: Der Eintrag bleibt für die Namen in Abrechnungen
 * erhalten (deleted_at). delete_protected = Löschsperre für Stammgeräte,
 * gilt auch beim Zurücksetzen des Systems.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('devices', function (Blueprint $table) {
            $table->boolean('delete_protected')->default(false);
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::table('devices', function (Blueprint $table) {
            $table->dropColumn('delete_protected');
            $table->dropSoftDeletes();
        });
    }
};
