<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Indexe la confidentialité, désormais filtrable dans la liste des courriers.
    public function up(): void
    {
        Schema::table('courriers', function (Blueprint $table) {
            $table->index('confidentialite');
        });
    }

    public function down(): void
    {
        Schema::table('courriers', function (Blueprint $table) {
            $table->dropIndex(['confidentialite']);
        });
    }
};
