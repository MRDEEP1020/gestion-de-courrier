<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Couleur du classeur, comme au bureau ; vide = couleur habituelle de sa forme.
    public function up(): void
    {
        Schema::table('dossiers_classement', function (Blueprint $table) {
            $table->string('couleur', 20)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('dossiers_classement', fn (Blueprint $table) => $table->dropColumn('couleur'));
    }
};
