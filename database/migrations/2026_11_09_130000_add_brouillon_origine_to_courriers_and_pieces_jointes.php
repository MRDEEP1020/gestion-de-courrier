<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Garde l'origine du scan sur le courrier et la pièce jointe, sans clé étrangère, car le brouillon est supprimé ensuite.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('courriers', function (Blueprint $table) {
            $table->unsignedBigInteger('brouillon_origine_id')->nullable()->index();
        });

        Schema::table('pieces_jointes', function (Blueprint $table) {
            $table->unsignedBigInteger('brouillon_origine_id')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('pieces_jointes', function (Blueprint $table) {
            $table->dropIndex(['brouillon_origine_id']);
            $table->dropColumn('brouillon_origine_id');
        });

        Schema::table('courriers', function (Blueprint $table) {
            $table->dropIndex(['brouillon_origine_id']);
            $table->dropColumn('brouillon_origine_id');
        });
    }
};
