<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Passe la confidentialité à une échelle numérique de 1 à 5, en convertissant les trois anciennes valeurs vers le bas de l'échelle.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('courriers', function (Blueprint $table) {
            $table->unsignedTinyInteger('confidentialite_niveau')->default(1)->after('confidentialite');
        });

        DB::table('courriers')->where('confidentialite', 'normale')->update(['confidentialite_niveau' => 1]);
        DB::table('courriers')->where('confidentialite', 'confidentiel')->update(['confidentialite_niveau' => 2]);
        DB::table('courriers')->where('confidentialite', 'tres_confidentiel')->update(['confidentialite_niveau' => 3]);

        // Retire l'ancien index avant de supprimer la colonne, puis le recrée sur la nouvelle.
        Schema::table('courriers', function (Blueprint $table) {
            $table->dropIndex(['confidentialite']);
        });

        Schema::table('courriers', function (Blueprint $table) {
            $table->dropColumn('confidentialite');
        });

        Schema::table('courriers', function (Blueprint $table) {
            $table->renameColumn('confidentialite_niveau', 'confidentialite');
        });

        Schema::table('courriers', function (Blueprint $table) {
            $table->index('confidentialite');
        });
    }

    public function down(): void
    {
        Schema::table('courriers', function (Blueprint $table) {
            $table->enum('confidentialite_str', ['normale', 'confidentiel', 'tres_confidentiel'])->default('normale')->after('confidentialite');
        });

        DB::table('courriers')->where('confidentialite', 1)->update(['confidentialite_str' => 'normale']);
        DB::table('courriers')->where('confidentialite', '>=', 2)->update(['confidentialite_str' => 'confidentiel']);
        DB::table('courriers')->where('confidentialite', '>=', 3)->update(['confidentialite_str' => 'tres_confidentiel']);

        Schema::table('courriers', function (Blueprint $table) {
            $table->dropIndex(['confidentialite']);
        });

        Schema::table('courriers', function (Blueprint $table) {
            $table->dropColumn('confidentialite');
        });

        Schema::table('courriers', function (Blueprint $table) {
            $table->renameColumn('confidentialite_str', 'confidentialite');
        });

        Schema::table('courriers', function (Blueprint $table) {
            $table->index('confidentialite');
        });
    }
};
