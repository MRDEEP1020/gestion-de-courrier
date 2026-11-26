<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Ajoute la date de la dernière analyse automatique, pour distinguer « pas encore analysé » de « aucune règle ne correspond ».
        Schema::table('courriers', function (Blueprint $table) {
            $table->timestamp('classement_analyse_le')->nullable()->after('classement_propose_le');
        });
    }

    public function down(): void
    {
        Schema::table('courriers', function (Blueprint $table) {
            $table->dropColumn('classement_analyse_le');
        });
    }
};
