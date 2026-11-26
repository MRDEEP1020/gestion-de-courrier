<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Ajoute la confiance moyenne de l'OCR, pour détecter un texte faux sur une photo floue.
        Schema::table('courriers', function (Blueprint $table) {
            $table->unsignedTinyInteger('ocr_confiance')->nullable()->after('ocr_statut');
        });
    }

    public function down(): void
    {
        Schema::table('courriers', function (Blueprint $table) {
            $table->dropColumn('ocr_confiance');
        });
    }
};
