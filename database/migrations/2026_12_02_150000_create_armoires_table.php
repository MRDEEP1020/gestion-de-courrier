<?php

use App\Models\Privilege;
use App\Models\Profil;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Armoires du bureau, leurs étagères et la place de chaque dossier de classement (vue armoire).
    public function up(): void
    {
        Schema::create('armoires', function (Blueprint $table) {
            $table->id();
            $table->string('nom');
            $table->string('salle')->nullable();
            $table->unsignedTinyInteger('nombre_etageres')->default(5);
            $table->foreignId('cree_par_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('dossiers_classement', function (Blueprint $table) {
            $table->foreignId('armoire_id')->nullable()->constrained('armoires')->nullOnDelete();
            $table->unsignedTinyInteger('etagere')->nullable();
            $table->string('support', 20)->default('classeur'); // classeur, suspendu, boite
        });

        // Base déjà en service : ajoute le seul nouveau privilège, sans rejouer le seeder complet.
        if (Profil::exists()) {
            $privilege = Privilege::firstOrCreate(['cle' => 'dossiers_classement.armoires'], [
                'nom' => 'Gérer les armoires',
                'description' => 'Créer, modifier et supprimer les armoires de la vue « Armoires ».',
                'type' => 'administratif',
            ]);

            if ($privilege->wasRecentlyCreated) {
                $privilege->profils()->syncWithoutDetaching(Profil::whereIn('nom', ['Administrateur', 'Responsable de service'])->pluck('id'));
            }
        }
    }

    public function down(): void
    {
        Schema::table('dossiers_classement', function (Blueprint $table) {
            $table->dropForeign(['armoire_id']);
            $table->dropColumn(['armoire_id', 'etagere', 'support']);
        });

        Schema::dropIfExists('armoires');
    }
};
