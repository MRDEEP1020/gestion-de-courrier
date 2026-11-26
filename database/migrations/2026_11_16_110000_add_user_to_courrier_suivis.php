<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Fait de la personne qui oriente le courrier le suiveur nommé.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('courrier_suivis', function (Blueprint $table) {
            $table->foreignId('user_id')->nullable()->after('service_id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('courrier_suivis', function (Blueprint $table) {
            $table->dropConstrainedForeignId('user_id');
        });
    }
};
