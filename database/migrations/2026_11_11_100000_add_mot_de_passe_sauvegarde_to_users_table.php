<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Ajoute le mot de passe de sauvegarde, chiffré, qui ouvre la copie de secours de la personne.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->text('mot_de_passe_sauvegarde')->nullable();
            $table->timestamp('mot_de_passe_sauvegarde_le')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['mot_de_passe_sauvegarde', 'mot_de_passe_sauvegarde_le']);
        });
    }
};
