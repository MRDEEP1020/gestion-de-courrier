<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('courriers', function (Blueprint $table) {
            // Ajoute les champs de la fiche de détail, tous facultatifs, en réutilisant l'échéance et l'organisation expéditrice.
            $table->string('dossier_reference')->nullable()->after('note_interne');
            $table->unsignedSmallInteger('sla_jours')->nullable()->after('type_traitement');
            $table->foreignId('service_responsable_id')->nullable()
                ->after('service_id')->constrained('services')->nullOnDelete();
            $table->string('reference_externe')->nullable()->after('numero_tampon_detecte');
        });
    }

    public function down(): void
    {
        Schema::table('courriers', function (Blueprint $table) {
            $table->dropConstrainedForeignId('service_responsable_id');
            $table->dropColumn(['dossier_reference', 'sla_jours', 'reference_externe']);
        });
    }
};
