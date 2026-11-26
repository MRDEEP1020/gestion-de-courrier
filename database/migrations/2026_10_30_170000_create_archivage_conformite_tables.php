<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Ajoute les tables de conformité de l'archivage électronique, sans modifier de colonne existante.
return new class extends Migration
{
    public function up(): void
    {
        // Crée le journal des consultations, en écriture seule.
        Schema::create('courrier_consultations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('courrier_id')->constrained('courriers')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 40);
            $table->unsignedBigInteger('piece_jointe_id')->nullable();
            $table->string('ip', 45)->nullable();
            $table->string('navigateur', 255)->nullable();
            $table->timestamp('created_at')->useCurrent()->index();
            $table->index(['courrier_id', 'created_at']);
            $table->index(['user_id', 'created_at']);
        });

        // Crée les empreintes SHA-256 des fichiers, scellées puis revérifiées chaque jour.
        Schema::create('empreintes_fichiers', function (Blueprint $table) {
            $table->id();
            // Distingue le document principal, la copie d'archive et la pièce jointe.
            $table->string('fichier_type', 20);
            $table->unsignedBigInteger('fichier_id');
            $table->string('chemin');
            $table->char('sha256', 64);
            $table->timestamp('scelle_le');
            $table->timestamp('verifie_le')->nullable();
            // Donne l'état de l'empreinte : ok, altérée, manquante ou détruite.
            $table->string('statut', 12)->default('ok')->index();
            $table->unique(['fichier_type', 'fichier_id']);
        });

        // Crée les durées de conservation par type de document.
        Schema::create('durees_conservation', function (Blueprint $table) {
            $table->id();
            $table->string('type_document')->unique();
            $table->unsignedSmallInteger('annees');
            $table->timestamps();
        });

        Schema::table('courriers', function (Blueprint $table) {
            // Ajoute la copie d'archive au format PDF/A, l'original restant intact.
            $table->string('fichier_pdfa_path')->nullable();
            // Ajoute la conservation : date d'archivage, échéance, prolongations et gel juridique.
            $table->timestamp('archive_le')->nullable();
            $table->date('conserver_jusqua')->nullable()->index();
            $table->unsignedSmallInteger('prolongation_annees')->default(0);
            $table->boolean('gel_juridique')->default(false);
        });

        Schema::table('parametres', function (Blueprint $table) {
            // Fixe 10 ans, durée usuelle des pièces commerciales et comptables, modifiable dans les paramètres.
            $table->unsignedSmallInteger('conservation_annees_defaut')->default(10);
        });
    }

    public function down(): void
    {
        Schema::table('parametres', fn (Blueprint $table) => $table->dropColumn('conservation_annees_defaut'));
        Schema::table('courriers', function (Blueprint $table) {
            $table->dropIndex(['conserver_jusqua']);
            $table->dropColumn(['fichier_pdfa_path', 'archive_le', 'conserver_jusqua', 'prolongation_annees', 'gel_juridique']);
        });
        Schema::dropIfExists('durees_conservation');
        Schema::dropIfExists('empreintes_fichiers');
        Schema::dropIfExists('courrier_consultations');
    }
};
