<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Rattache un utilisateur à une ou plusieurs entités de travail, dont une principale, avec une fonction libre.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organization_unit_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_unit_id')->constrained('organization_units')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->boolean('is_primary')->default(false);
            $table->string('role_in_unit')->nullable();
            $table->timestamps();

            $table->unique(['organization_unit_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('organization_unit_user');
    }
};
