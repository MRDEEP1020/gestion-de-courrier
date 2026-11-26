<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Rattache un utilisateur à un service, pour lui affecter des courriers, sans l'imposer à un administrateur.
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('service_id')->nullable()->after('profil_id')
                ->constrained('services')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('service_id');
        });
    }
};
