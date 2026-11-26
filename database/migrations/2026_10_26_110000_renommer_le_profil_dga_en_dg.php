<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Renomme le profil « DGA » en « DG », sans rien changer si le profil n'existe pas ou si « DG » existe déjà.
return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('profils')->where('nom', 'DG')->exists()) {
            return;
        }

        DB::table('profils')->where('nom', 'DGA')->update(['nom' => 'DG']);
    }

    public function down(): void
    {
        if (DB::table('profils')->where('nom', 'DGA')->exists()) {
            return;
        }

        DB::table('profils')->where('nom', 'DG')->update(['nom' => 'DGA']);
    }
};
