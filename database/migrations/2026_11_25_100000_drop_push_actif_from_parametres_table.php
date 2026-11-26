<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Retire l'interrupteur administrateur des notifications push : elles sont désormais toujours actives,
// chaque utilisateur connecté étant invité à les autoriser dans son navigateur (bandeau à la WhatsApp Web).
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('parametres', 'push_actif')) {
            Schema::table('parametres', function (Blueprint $table) {
                $table->dropColumn('push_actif');
            });
        }
    }

    public function down(): void
    {
        Schema::table('parametres', function (Blueprint $table) {
            $table->boolean('push_actif')->default(false);
        });
    }
};
