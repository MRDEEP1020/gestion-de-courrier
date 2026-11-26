<?php

namespace App\Jobs;

use App\Events\ClassementPropose;
use App\Models\Courrier;
use App\Models\CourrierHistorique;
use App\Models\MotCle;
use App\Services\ClassificationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class IndexCourrierJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    // Classe et indexe automatiquement un courrier, à l'enregistrement puis après l'OCR, jamais en synchrone.
    // Abandonne sans échec si le courrier n'existe plus (ex. tâche relancée après sa suppression).
    public $deleteWhenMissingModels = true;

    public function __construct(public Courrier $courrier) {}

    public function handle(ClassificationService $classification): void
    {
        // Calcule la proposition hors transaction, sur les champs métier.
        $courrierPourClassement = $this->courrier->fresh(['motsCles']);
        $proposition = $classification->classer($courrierPourClassement);
        $texteOcr = $courrierPourClassement->texteOcrExploitable();
        $courrierId = $courrierPourClassement->id;

        $premiereAnalyse = false;
        $changement = false;

        DB::transaction(function () use ($courrierId, $classification, $proposition, $texteOcr, &$changement, &$premiereAnalyse) {
            // Relit et verrouille le courrier dans la transaction, pour que deux analyses simultanées ne dupliquent pas l'historique.
            $courrier = Courrier::whereKey($courrierId)->lockForUpdate()->firstOrFail();

            $premiereAnalyse = $courrier->classement_analyse_le === null;

            // Calcule les étiquettes des règles et des mots-clés en une passe, sans écraser celles posées à la main.
            $this->attacher($courrier, [
                'regle' => $proposition['tags'],
                'ocr' => $classification->extraireMotsCles($texteOcr),
            ]);

            // Date toujours l'analyse, pour distinguer « pas encore analysé » de « aucune règle ne correspond ».
            $courrier->update(['classement_analyse_le' => now()]);

            if ($proposition['type_document'] === null && $proposition['service_id'] === null) {
                // Retire une proposition en attente qui ne tient plus, sans toucher à une décision déjà prise.
                if ($courrier->classement_statut === 'propose') {
                    $courrier->update([
                        'classement_statut' => 'non_classe',
                        'type_document_propose' => null,
                        'service_propose_id' => null,
                        'classement_regle_id' => null,
                        'classement_propose_le' => null,
                    ]);

                    CourrierHistorique::create([
                        'courrier_id' => $courrier->id,
                        'auteur_id' => null,
                        'action' => 'classement_retire',
                        'commentaire' => 'Plus aucune règle ne correspond après modification du courrier',
                    ]);

                    $changement = true;
                }

                return;
            }

            $identique = $courrier->type_document_propose === $proposition['type_document']
                && (int) $courrier->service_propose_id === (int) $proposition['service_id'];

            // Ne remet en cause une décision de l'agent que si la proposition change.
            if ($identique && $courrier->classement_statut !== 'non_classe') {
                return;
            }

            $courrier->update([
                'classement_statut' => 'propose',
                'type_document_propose' => $proposition['type_document'],
                'service_propose_id' => $proposition['service_id'],
                'classement_regle_id' => $proposition['regle_id'],
                'classement_propose_le' => now(),
            ]);

            // Trace l'analyse en distinguant l'origine du type et celle du service.
            $segmentService = match ($proposition['service_source']) {
                'historique' => ", service proposé d'après l'historique de cet expéditeur",
                'regle' => ', service proposé',
                default => '',
            };

            CourrierHistorique::create([
                'courrier_id' => $courrier->id,
                'auteur_id' => null,
                'action' => 'classement_propose',
                'commentaire' => sprintf(
                    'Règle « %s » : %s%s',
                    $proposition['regle_nom'],
                    $proposition['type_document'] ? "type « {$proposition['type_document']} »" : 'type inchangé',
                    $segmentService,
                ),
            ]);

            $changement = true;
        });

        if ($changement || $premiereAnalyse) {
            try {
                ClassementPropose::dispatch($courrierId);
            } catch (Throwable $e) {
                report($e);
            }
        }
    }

    /** @param array<string, string[]> $libellesParSource  source => libellés, par ordre de priorité */
    private function attacher(Courrier $courrier, array $libellesParSource): void
    {
        // Relit en base les libellés déjà présents, sans se fier à la relation chargée avant l'analyse.
        $existants = $courrier->motsCles()->pluck('libelle')->all();

        foreach ($libellesParSource as $source => $libelles) {
            foreach ($libelles as $libelle) {
                $libelle = ClassificationService::libelle($libelle);

                if ($libelle === '' || in_array($libelle, $existants, true)) {
                    continue;
                }

                try {
                    $motCle = MotCle::firstOrCreate(['libelle' => $libelle]);
                    $courrier->motsCles()->attach($motCle->id, ['source' => $source]);
                } catch (UniqueConstraintViolationException) {
                    // Ignore l'étiquette qui existe déjà, ajoutée par une analyse parallèle.
                }

                $existants[] = $libelle;
            }
        }
    }

    // Journalise l'échec de façon exploitable.
    public function failed(?Throwable $exception): void
    {
        Log::error('Échec du classement automatique', [
            'courrier_id' => $this->courrier->id,
            'numero_reference' => $this->courrier->numero_reference,
            'erreur' => $exception?->getMessage(),
        ]);
    }

    public function backoff(): array
    {
        return [10, 30, 60];
    }
}
