<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('courriers', function (Blueprint $table) {
            // Ajoute le chronomètre de traitement à la minute près, avec son départ, sa fin prévue et son arrêt à la clôture.
            $table->timestamp('chrono_debut_le')->nullable()->after('date_limite');
            $table->timestamp('chrono_fin_le')->nullable()->after('chrono_debut_le')->index();
            $table->timestamp('chrono_arrete_le')->nullable()->after('chrono_fin_le');
        });
    }

    public function down(): void
    {
        Schema::table('courriers', function (Blueprint $table) {
            // Retire l'index avant la colonne, comme SQLite l'exige.
            $table->dropIndex(['chrono_fin_le']);
            $table->dropColumn(['chrono_debut_le', 'chrono_fin_le', 'chrono_arrete_le']);
        });
    }
};
