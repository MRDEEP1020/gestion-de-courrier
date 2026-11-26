<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Range un courrier dans au plus un dossier, qui redevient non classé si le dossier disparaît.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('courriers', function (Blueprint $table) {
            $table->foreignId('dossier_classement_id')->nullable()->after('service_id')
                ->constrained('dossiers_classement')->nullOnDelete();
            $table->index('dossier_classement_id');
        });
    }

    public function down(): void
    {
        Schema::table('courriers', function (Blueprint $table) {
            $table->dropConstrainedForeignId('dossier_classement_id');
        });
    }
};
