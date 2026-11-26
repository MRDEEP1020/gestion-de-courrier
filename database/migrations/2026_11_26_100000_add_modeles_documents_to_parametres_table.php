<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Ajoute les textes modifiables des documents PDF (bordereau, accusé de réception, rapports), comme le modèle de décharge :
// les textes par défaut du code s'appliquent tant qu'ils ne sont pas modifiés.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('parametres', function (Blueprint $table) {
            $table->json('modeles_documents')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('parametres', function (Blueprint $table) {
            $table->dropColumn('modeles_documents');
        });
    }
};
