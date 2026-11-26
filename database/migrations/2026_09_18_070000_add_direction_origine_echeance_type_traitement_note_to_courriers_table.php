<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('courriers', function (Blueprint $table) {
            // Ajoute les champs de la fiche à modifier, tous facultatifs.
            $table->foreignId('direction_origine_id')->nullable()
                ->after('service_id')->constrained('services')->nullOnDelete();
            $table->date('echeance')->nullable()->after('date_mouvement');
            $table->string('type_traitement')->nullable()->after('mode_reception');
            $table->string('expediteur_fonction')->nullable()->after('expediteur_nom');
            $table->text('note_interne')->nullable()->after('destinataire');
        });
    }

    public function down(): void
    {
        Schema::table('courriers', function (Blueprint $table) {
            $table->dropConstrainedForeignId('direction_origine_id');
            $table->dropColumn(['echeance', 'type_traitement', 'expediteur_fonction', 'note_interne']);
        });
    }
};
