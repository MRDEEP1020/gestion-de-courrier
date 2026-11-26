<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Donne à un utilisateur un périmètre de visibilité des courriers, distinct de son lieu de travail.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organization_unit_perimetre_user', function (Blueprint $table) {
            $table->foreignId('organization_unit_id')->constrained('organization_units')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->primary(['organization_unit_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('organization_unit_perimetre_user');
    }
};
