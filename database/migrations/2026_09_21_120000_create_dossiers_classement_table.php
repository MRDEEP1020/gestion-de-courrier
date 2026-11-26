<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Crée la table des dossiers de classement, qui se référence elle-même par son dossier parent.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dossiers_classement', function (Blueprint $table) {
            $table->id();
            $table->string('nom');
            $table->text('description')->nullable();

            $table->foreignId('parent_id')->nullable()
                ->constrained('dossiers_classement')->nullOnDelete();

            // Autorise un dossier transverse, rattaché à aucun service.
            $table->foreignId('service_id')->nullable()
                ->constrained('services')->nullOnDelete();

            $table->foreignId('responsable_id')->nullable()
                ->constrained('users')->nullOnDelete();

            // Garde le dossier même si son créateur disparaît.
            $table->foreignId('cree_par_id')->nullable()
                ->constrained('users')->nullOnDelete();

            // Donne au dossier son propre statut, distinct de celui du courrier.
            $table->string('statut')->default('actif');

            // Garde la référence du rangement physique, par exemple l'armoire et le niveau.
            $table->string('reference_localisation_physique')->nullable();

            $table->timestamps();
            $table->softDeletes(); // Suppression logique, jamais physique.

            $table->index('parent_id');
            $table->index('service_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dossiers_classement');
    }
};
