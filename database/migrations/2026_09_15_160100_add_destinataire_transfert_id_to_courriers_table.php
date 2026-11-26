<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Garde la personne choisie pour le transfert, vide pour les courriers transférés avant ou qui n'ont jamais été transférés.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('courriers', function (Blueprint $table) {
            $table->foreignId('destinataire_transfert_id')->nullable()->after('service_propose_id')->constrained('users')->nullOnDelete();
            $table->index('destinataire_transfert_id');
        });
    }

    public function down(): void
    {
        Schema::table('courriers', function (Blueprint $table) {
            $table->dropConstrainedForeignId('destinataire_transfert_id');
        });
    }
};
