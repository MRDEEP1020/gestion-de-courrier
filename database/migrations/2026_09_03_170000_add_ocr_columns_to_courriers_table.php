<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Ajoute le texte extrait par l'OCR et son statut, distincts de l'étape du circuit.
        Schema::table('courriers', function (Blueprint $table) {
            $table->longText('texte_ocr')->nullable()->after('fichier_path');
            $table->enum('ocr_statut', ['non_traite', 'en_cours', 'reussi', 'echec_qualite', 'echec'])
                ->default('non_traite')
                ->after('texte_ocr');
            $table->timestamp('ocr_traite_le')->nullable()->after('ocr_statut');
        });
    }

    public function down(): void
    {
        Schema::table('courriers', function (Blueprint $table) {
            $table->dropColumn(['texte_ocr', 'ocr_statut', 'ocr_traite_le']);
        });
    }
};
