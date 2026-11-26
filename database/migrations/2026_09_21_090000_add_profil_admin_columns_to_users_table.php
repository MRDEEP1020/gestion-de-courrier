<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Ajoute les colonnes de la page des utilisateurs : téléphone, poste, photo, statut, dernière connexion et niveau de confidentialité.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('telephone')->nullable()->after('email');
            $table->string('poste')->nullable()->after('telephone');
            $table->string('photo_path')->nullable()->after('poste');
            $table->boolean('actif')->default(true)->after('photo_path');
            $table->timestamp('derniere_connexion_le')->nullable()->after('actif');
            $table->unsignedTinyInteger('niveau_confidentialite')->default(1)->after('derniere_connexion_le');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['telephone', 'poste', 'photo_path', 'actif', 'derniere_connexion_le', 'niveau_confidentialite']);
        });
    }
};
