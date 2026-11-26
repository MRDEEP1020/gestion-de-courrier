<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Remplace le champ libre des coordonnées par trois colonnes : téléphone, e-mail et adresse.
    public function up(): void
    {
        Schema::table('courriers', function (Blueprint $table) {
            $table->string('expediteur_telephone')->nullable()->after('expediteur_organisation');
            $table->string('expediteur_email')->nullable()->after('expediteur_telephone');
            $table->string('expediteur_adresse')->nullable()->after('expediteur_email');
            $table->dropColumn('expediteur_coordonnees');
        });
    }

    public function down(): void
    {
        Schema::table('courriers', function (Blueprint $table) {
            $table->string('expediteur_coordonnees')->nullable()->after('expediteur_organisation');
            $table->dropColumn(['expediteur_telephone', 'expediteur_email', 'expediteur_adresse']);
        });
    }
};
