<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Rend le compteur de numéros global par année, le service pouvant être inconnu à la création d'un courrier entrant.
    public function up(): void
    {
        // Vide la table avant de la restructurer, car les lignes par service entreraient en collision avec la nouvelle contrainte.
        DB::table('numero_sequences')->delete();

        // Rend chaque étape rejouable, car une migration MySQL interrompue ne peut pas être annulée.
        if (Schema::hasColumn('numero_sequences', 'service_id')) {
            Schema::table('numero_sequences', function (Blueprint $table) {
                $table->dropUnique(['annee', 'service_id']);
                $table->dropForeign(['service_id']);
                $table->dropColumn('service_id');
            });
        }

        if (! collect(Schema::getIndexes('numero_sequences'))->contains('name', 'numero_sequences_annee_unique')) {
            Schema::table('numero_sequences', function (Blueprint $table) {
                $table->unique('annee');
            });
        }
    }

    public function down(): void
    {
        Schema::table('numero_sequences', function (Blueprint $table) {
            $table->dropUnique(['annee']);
            $table->foreignId('service_id')->nullable()->constrained('services')->restrictOnDelete();
            $table->unique(['annee', 'service_id']);
        });
    }
};
