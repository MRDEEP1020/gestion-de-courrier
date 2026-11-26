<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Rend modifiables le préfixe et le nombre de chiffres du numéro de décharge, sans changer les numéros déjà émis.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('parametres', function (Blueprint $table) {
            $table->string('decharge_numero_prefixe', 10)->default('ACC');
            $table->unsignedTinyInteger('decharge_numero_chiffres')->default(6);
        });
    }

    public function down(): void
    {
        Schema::table('parametres', function (Blueprint $table) {
            $table->dropColumn(['decharge_numero_prefixe', 'decharge_numero_chiffres']);
        });
    }
};
