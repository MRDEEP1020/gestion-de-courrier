<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Assigne un privilège à un utilisateur précis, en plus de ceux de son profil, sans retrait possible.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('privilege_user', function (Blueprint $table) {
            $table->foreignId('privilege_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->primary(['privilege_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('privilege_user');
    }
};
