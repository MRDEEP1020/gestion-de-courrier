<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Demande du 2026-12-04 : la date de réception se saisit avec l'heure. Les courriers existants gardent leur date (00:00).
    public function up(): void
    {
        Schema::table('courriers', function (Blueprint $table) {
            $table->dateTime('date_mouvement')->change();
        });
    }

    public function down(): void
    {
        Schema::table('courriers', function (Blueprint $table) {
            $table->date('date_mouvement')->change();
        });
    }
};
