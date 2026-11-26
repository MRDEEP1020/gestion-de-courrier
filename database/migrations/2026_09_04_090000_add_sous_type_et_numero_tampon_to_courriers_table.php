<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('courriers', function (Blueprint $table) {
            // Ajoute le sous-type de sinistre, matériel ou corporel, facultatif.
            $table->string('sous_type_sinistre', 20)->nullable()->after('type_document');

            // Ajoute le numéro lu sur le tampon d'entrée, à titre indicatif, sans jamais alimenter le numéro de référence.
            $table->string('numero_tampon_detecte', 160)->nullable()->after('numero_reference');
        });
    }

    public function down(): void
    {
        Schema::table('courriers', function (Blueprint $table) {
            $table->dropColumn(['sous_type_sinistre', 'numero_tampon_detecte']);
        });
    }
};
