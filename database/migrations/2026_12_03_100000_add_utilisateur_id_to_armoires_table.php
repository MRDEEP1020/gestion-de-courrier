<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Demande du 2026-12-03 : chaque armoire appartient à une personne, qui seule la voit. Les armoires existantes
    // reviennent à la personne qui les a créées.
    public function up(): void
    {
        Schema::table('armoires', function (Blueprint $table) {
            $table->foreignId('utilisateur_id')->nullable()->after('salle')->constrained('users')->nullOnDelete();
        });

        DB::table('armoires')->whereNull('utilisateur_id')->update(['utilisateur_id' => DB::raw('cree_par_id')]);
    }

    public function down(): void
    {
        Schema::table('armoires', function (Blueprint $table) {
            $table->dropConstrainedForeignId('utilisateur_id');
        });
    }
};
