<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Annule l'extension de la table des services, remplacée par la table de l'organigramme, sans perte de données.
return new class extends Migration
{
    public function up(): void
    {
        // Vérifie l'existence des colonnes avant de les supprimer, pour reprendre une migration appliquée à moitié.
        Schema::table('services', function (Blueprint $table) {
            if (Schema::hasColumn('services', 'deleted_at')) {
                $table->dropSoftDeletes();
            }

            if (Schema::hasColumn('services', 'type')) {
                $table->dropColumn('type');
            }
        });

        if (Schema::hasColumn('services', 'parent_id')) {
            // Supprime d'abord la contrainte, puis l'index, car MySQL refuse l'inverse.
            Schema::table('services', function (Blueprint $table) {
                $table->dropForeign(['parent_id']);
            });

            Schema::table('services', function (Blueprint $table) {
                $table->dropIndex(['parent_id']);
            });

            Schema::table('services', function (Blueprint $table) {
                $table->dropColumn('parent_id');
            });
        }
    }

    public function down(): void
    {
        Schema::table('services', function (Blueprint $table) {
            $table->foreignId('parent_id')->nullable()->after('id')
                ->constrained('services')->nullOnDelete();
            $table->string('type')->default('service')->after('parent_id');
            $table->softDeletes();
            $table->index('parent_id');
        });
    }
};
