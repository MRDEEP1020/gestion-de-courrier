<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Permet à un service de suivi de garder la lecture et les notifications sur les courriers qu'il transmet.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('services', function (Blueprint $table) {
            $table->boolean('suivi_transmissions')->default(false);
        });

        Schema::create('courrier_suivis', function (Blueprint $table) {
            $table->id();
            $table->foreignId('courrier_id')->constrained()->cascadeOnDelete();
            $table->foreignId('service_id')->constrained('services')->cascadeOnDelete();
            $table->timestamp('created_at')->nullable();
            $table->unique(['courrier_id', 'service_id']);
        });

        DB::table('services')->where('nom', 'like', '%ourtage%')->update(['suivi_transmissions' => true]);
    }

    public function down(): void
    {
        Schema::dropIfExists('courrier_suivis');
        Schema::table('services', fn (Blueprint $table) => $table->dropColumn('suivi_transmissions'));
    }
};
