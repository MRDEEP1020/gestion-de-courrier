<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Ajoute l'interrupteur des notifications push, activé par l'administrateur pour tous les utilisateurs.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('parametres', function (Blueprint $table) {
            // Coupé tant que l'administrateur ne l'a pas activé dans Paramètres système.
            $table->boolean('push_actif')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('parametres', function (Blueprint $table) {
            $table->dropColumn('push_actif');
        });
    }
};
