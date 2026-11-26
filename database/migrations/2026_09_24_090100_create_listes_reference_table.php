<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Crée les listes de référence gérables depuis l'interface, une valeur protégée ne pouvant pas être renommée.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('listes_reference', function (Blueprint $table) {
            $table->id();
            $table->string('type'); // type_document | mode_reception | priorite
            $table->string('valeur');
            $table->unsignedSmallInteger('ordre')->default(0);
            $table->boolean('actif')->default(true);
            $table->boolean('protege')->default(false);
            $table->timestamps();

            $table->unique(['type', 'valeur']);
            $table->index(['type', 'actif', 'ordre']);
        });

        $maintenant = now();

        $typesDocument = [
            'Lettre', 'Sinistre', 'Réclamation', 'Facture', 'Demande',
            'Proposition commerciale', 'Convocation', 'Relevé ou bordereau',
            'Contrat ou avenant',
        ];
        $lignes = [];
        foreach ($typesDocument as $i => $valeur) {
            $lignes[] = [
                'type' => 'type_document',
                'valeur' => $valeur,
                'ordre' => $i,
                'actif' => true,
                // Protège « Sinistre », dont une règle dépend de la chaîne exacte.
                'protege' => $valeur === 'Sinistre',
                'created_at' => $maintenant,
                'updated_at' => $maintenant,
            ];
        }

        $modesReception = ['depot_physique', 'email', 'poste', 'fax'];
        foreach ($modesReception as $i => $valeur) {
            $lignes[] = [
                'type' => 'mode_reception',
                'valeur' => $valeur,
                'ordre' => $i,
                'actif' => true,
                // Protège « email », « fax » et « dépôt physique », que le code écrit tels quels.
                'protege' => in_array($valeur, ['depot_physique', 'email', 'fax'], true),
                'created_at' => $maintenant,
                'updated_at' => $maintenant,
            ];
        }

        $priorites = ['basse', 'normale', 'haute', 'urgente'];
        foreach ($priorites as $i => $valeur) {
            $lignes[] = [
                'type' => 'priorite',
                'valeur' => $valeur,
                'ordre' => $i,
                'actif' => true,
                // Protège les quatre valeurs qui pilotent les couleurs dans les vues.
                'protege' => true,
                'created_at' => $maintenant,
                'updated_at' => $maintenant,
            ];
        }

        DB::table('listes_reference')->insert($lignes);
    }

    public function down(): void
    {
        Schema::dropIfExists('listes_reference');
    }
};
