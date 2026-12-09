<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Armoires séparées au milieu ou larges : plusieurs compartiments côte à côte sur chaque étagère.
    public function up(): void
    {
        Schema::table('armoires', function (Blueprint $table) {
            $table->unsignedTinyInteger('nombre_colonnes')->default(1);
        });

        Schema::table('dossiers_classement', function (Blueprint $table) {
            $table->unsignedTinyInteger('colonne')->default(1);
        });
    }

    public function down(): void
    {
        Schema::table('armoires', fn (Blueprint $table) => $table->dropColumn('nombre_colonnes'));
        Schema::table('dossiers_classement', fn (Blueprint $table) => $table->dropColumn('colonne'));
    }
};
