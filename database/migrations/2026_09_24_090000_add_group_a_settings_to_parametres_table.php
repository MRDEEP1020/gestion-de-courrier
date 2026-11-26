<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Ajoute cinq réglages numériques, d'anciennes constantes, avec les mêmes valeurs par défaut.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('parametres', function (Blueprint $table) {
            // Échelle de confidentialité.
            $table->unsignedTinyInteger('niveau_confidentialite_max')->default(5);
            // Résolution minimale d'une image, en pixels.
            $table->unsignedSmallInteger('scan_resolution_minimale')->default(600);
            // Confiance minimale de l'OCR, en pourcentage.
            $table->unsignedTinyInteger('ocr_confiance_minimale')->default(55);
            // Longueur minimale du texte OCR, en caractères.
            $table->unsignedSmallInteger('ocr_longueur_minimale_texte')->default(20);
            // Période du délai moyen, en jours.
            $table->unsignedSmallInteger('dashboard_delai_moyen_periode_jours')->default(90);
        });

        DB::table('parametres')->where('id', 1)->update([
            'niveau_confidentialite_max' => 5,
            'scan_resolution_minimale' => 600,
            'ocr_confiance_minimale' => 55,
            'ocr_longueur_minimale_texte' => 20,
            'dashboard_delai_moyen_periode_jours' => 90,
        ]);
    }

    public function down(): void
    {
        Schema::table('parametres', function (Blueprint $table) {
            $table->dropColumn([
                'niveau_confidentialite_max',
                'scan_resolution_minimale',
                'ocr_confiance_minimale',
                'ocr_longueur_minimale_texte',
                'dashboard_delai_moyen_periode_jours',
            ]);
        });
    }
};
