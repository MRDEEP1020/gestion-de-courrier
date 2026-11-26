<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Indexe la date de mouvement, filtrée par plage dans la liste des courriers.
    public function up(): void
    {
        Schema::table('courriers', function (Blueprint $table) {
            $table->index('date_mouvement');
        });
    }

    public function down(): void
    {
        Schema::table('courriers', function (Blueprint $table) {
            $table->dropIndex(['date_mouvement']);
        });
    }
};
