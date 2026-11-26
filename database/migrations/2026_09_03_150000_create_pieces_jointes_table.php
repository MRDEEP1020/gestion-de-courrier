<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Crée les pièces jointes, liées au courrier mais distinctes du document principal, sans jamais être modifiées.
        Schema::create('pieces_jointes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('courrier_id')->constrained('courriers')->cascadeOnDelete();
            $table->string('fichier_path');
            $table->string('nom_original');
            $table->string('type_mime');
            $table->unsignedBigInteger('taille');
            $table->timestamp('created_at')->useCurrent();

            $table->index('courrier_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pieces_jointes');
    }
};
