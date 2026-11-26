<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Liste les services qu'un agent peut choisir pour un pli confidentiel, le destinataire réel restant toujours un utilisateur.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('destinataires_transfert_services', function (Blueprint $table) {
            $table->foreignId('agent_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('service_id')->constrained('services')->cascadeOnDelete();
            $table->primary(['agent_id', 'service_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('destinataires_transfert_services');
    }
};
