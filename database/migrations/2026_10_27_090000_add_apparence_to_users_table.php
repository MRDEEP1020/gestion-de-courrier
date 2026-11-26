<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Enregistre l'apparence choisie sur le compte, clair par défaut, pour qu'elle ne s'applique pas à la personne suivante sur le poste.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('apparence', 10)->default('light')->after('niveau_confidentialite');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('apparence');
        });
    }
};
