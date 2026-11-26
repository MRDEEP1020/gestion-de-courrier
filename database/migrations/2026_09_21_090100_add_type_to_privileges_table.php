<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Ajoute le type de chaque privilège, lecture, écriture ou administratif, et le remplit pour les privilèges existants.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('privileges', function (Blueprint $table) {
            $table->enum('type', ['lecture', 'ecriture', 'administratif'])->default('ecriture')->after('description');
        });

        DB::table('privileges')->where('cle', 'like', '%voir_%')->orWhere('cle', 'courriers.rechercher')->orWhere('cle', 'dashboard.taches_du_jour')
            ->update(['type' => 'lecture']);

        DB::table('privileges')->where('cle', 'like', '%gerer%')
            ->update(['type' => 'administratif']);
    }

    public function down(): void
    {
        Schema::table('privileges', function (Blueprint $table) {
            $table->dropColumn('type');
        });
    }
};
