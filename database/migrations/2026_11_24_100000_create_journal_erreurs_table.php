<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Garde les exceptions et les erreurs HTTP pour la page « Moniteur d'erreurs ».
    public function up(): void
    {
        Schema::create('journal_erreurs', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('code')->default(500)->index();
            $table->string('exception')->nullable();
            $table->text('message')->nullable();
            $table->string('url', 500)->nullable();
            $table->string('methode', 10)->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('ip', 45)->nullable();
            $table->string('fichier', 500)->nullable();
            $table->longText('trace')->nullable();
            $table->timestamp('vu_le')->nullable()->index();
            $table->timestamp('created_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('journal_erreurs');
    }
};
