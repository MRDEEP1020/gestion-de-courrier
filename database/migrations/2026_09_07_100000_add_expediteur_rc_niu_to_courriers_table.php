<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Ajoute les numéros du registre du commerce et d'identifiant fiscal de l'expéditeur, dans des colonnes dédiées.
    public function up(): void
    {
        Schema::table('courriers', function (Blueprint $table) {
            $table->string('expediteur_rc')->nullable()->after('expediteur_coordonnees');
            $table->string('expediteur_niu')->nullable()->after('expediteur_rc');
        });
    }

    public function down(): void
    {
        Schema::table('courriers', function (Blueprint $table) {
            $table->dropColumn(['expediteur_rc', 'expediteur_niu']);
        });
    }
};
