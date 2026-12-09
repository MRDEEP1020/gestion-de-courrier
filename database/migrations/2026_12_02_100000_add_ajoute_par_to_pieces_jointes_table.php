<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Retient qui a ajouté chaque pièce jointe ; les anciennes restent sans auteur et ne sont copiées chez personne.
    public function up(): void
    {
        Schema::table('pieces_jointes', function (Blueprint $table) {
            $table->foreignId('ajoute_par_id')->nullable()->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('pieces_jointes', function (Blueprint $table) {
            $table->dropForeign(['ajoute_par_id']);
            $table->dropColumn('ajoute_par_id');
        });
    }
};
