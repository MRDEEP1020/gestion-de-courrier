<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Garde la langue choisie par chaque personne, pour ses e-mails et notifications (vide = français).
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('langue', 5)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('langue');
        });
    }
};
