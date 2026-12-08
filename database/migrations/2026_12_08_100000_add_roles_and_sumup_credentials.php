<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /*
     * - users.role: "admin" darf alles, "staff" nur den Betrieb
     *   (Kasse, Bestellungen, Abrechnungen). Bestehende Benutzer
     *   hatten bisher vollen Zugriff und werden Admins.
     * - sumup_credentials: im Admin gepflegte SumUp-Zugangsdaten
     *   (verschlüsselt). Leere Felder fallen auf die .env zurück.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('role', 20)->default('staff')->after('email');
        });

        DB::table('users')->update(['role' => 'admin']);

        Schema::create('sumup_credentials', function (Blueprint $table) {
            $table->id();
            $table->string('key', 64)->unique();
            $table->text('value');

            $table->foreignId('updated_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sumup_credentials');

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('role');
        });
    }
};
