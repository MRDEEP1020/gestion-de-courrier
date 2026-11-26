<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Partage un dossier avec un utilisateur précis, sans passer par un privilège.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dossier_classement_user', function (Blueprint $table) {
            $table->foreignId('dossier_classement_id')->constrained('dossiers_classement')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->primary(['dossier_classement_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dossier_classement_user');
    }
};
