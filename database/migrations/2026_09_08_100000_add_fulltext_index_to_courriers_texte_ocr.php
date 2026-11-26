<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Ajoute un index plein texte sur le texte OCR pour la recherche, ignoré avec SQLite qui n'en a pas.
    public function up(): void
    {
        if (Schema::getConnection()->getDriverName() !== 'mysql') {
            return;
        }

        Schema::table('courriers', function (Blueprint $table) {
            $table->fullText('texte_ocr');
        });
    }

    public function down(): void
    {
        if (Schema::getConnection()->getDriverName() !== 'mysql') {
            return;
        }

        Schema::table('courriers', function (Blueprint $table) {
            $table->dropFullText(['texte_ocr']);
        });
    }
};
