<?php

use App\Services\SlaCalculatorService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('courriers', function (Blueprint $table) {
            // Stocke et indexe la date limite, recalculée quand l'une de ses sources change.
            $table->date('date_limite')->nullable()->after('echeance')->index();
            // Évite les alertes en double : une avant l'échéance, puis des relances tant que le retard dure.
            $table->timestamp('alerte_risque_le')->nullable()->after('date_limite');
            $table->timestamp('alerte_retard_le')->nullable()->after('alerte_risque_le');
        });

        // Rattrape les courriers existants avec les mêmes règles.
        DB::table('courriers')->orderBy('id')->chunkById(500, function ($courriers) {
            foreach ($courriers as $courrier) {
                $dateLimite = SlaCalculatorService::calculerDateLimite(
                    $courrier->echeance,
                    $courrier->sla_jours,
                    $courrier->type_document,
                    $courrier->date_mouvement,
                );

                DB::table('courriers')->where('id', $courrier->id)->update(['date_limite' => $dateLimite?->toDateString()]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('courriers', function (Blueprint $table) {
            // Retire l'index avant la colonne, comme SQLite l'exige.
            $table->dropIndex(['date_limite']);
            $table->dropColumn(['date_limite', 'alerte_risque_le', 'alerte_retard_le']);
        });
    }
};
