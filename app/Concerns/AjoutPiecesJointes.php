<?php

namespace App\Concerns;

use App\Models\Courrier;
use App\Services\PieceJointeService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Throwable;

// Permet d'ajouter plusieurs pièces jointes à un courrier, en plusieurs sélections, chacune retirable avant l'enregistrement.
trait AjoutPiecesJointes
{
    public array $piecesJointes = [];

    public array $nouvellesPiecesJointes = [];

    protected static function maxPiecesJointes(): int
    {
        return 10;
    }

    protected static function reglesPieceJointe(): array
    {
        return ['file', 'mimes:pdf,jpg,jpeg,png', 'extensions:pdf,jpg,jpeg,png', 'max:10240'];
    }

    // Vérifie chaque sélection avant de l'ajouter, un fichier refusé n'empêchant pas les suivants.
    public function updatedNouvellesPiecesJointes(): void
    {
        $this->resetErrorBag('piecesJointes');

        $validateur = Validator::make(
            ['fichiers' => $this->nouvellesPiecesJointes],
            ['fichiers.*' => self::reglesPieceJointe()],
            [],
            ['fichiers.*' => __('pièce jointe')],
        );

        if ($validateur->fails()) {
            $this->nouvellesPiecesJointes = [];
            $this->addError('piecesJointes', $validateur->errors()->first());

            return;
        }

        $this->piecesJointes = array_values(array_merge($this->piecesJointes, $this->nouvellesPiecesJointes));
        $this->nouvellesPiecesJointes = [];

        if (count($this->piecesJointes) > self::maxPiecesJointes()) {
            $this->piecesJointes = array_slice($this->piecesJointes, 0, self::maxPiecesJointes());
            $this->addError('piecesJointes', __(':n pièces jointes au maximum par courrier.', ['n' => self::maxPiecesJointes()]));
        }
    }

    public function retirerPieceJointe(int $index): void
    {
        unset($this->piecesJointes[$index]);
        $this->piecesJointes = array_values($this->piecesJointes);
        $this->resetErrorBag('piecesJointes');
    }

    // Revérifie les règles à l'enregistrement, sans faire confiance à l'état posté.
    protected function reglesPiecesJointes(): array
    {
        return [
            'piecesJointes' => ['array', 'max:'.self::maxPiecesJointes()],
            'piecesJointes.*' => self::reglesPieceJointe(),
        ];
    }

    // Rattache chaque fichier au courrier et renvoie le nombre d'échecs, sans qu'un échec annule le reste.
    protected function attacherPiecesJointes(Courrier $courrier, PieceJointeService $service): int
    {
        $echecs = 0;

        foreach ($this->piecesJointes as $fichier) {
            try {
                $service->attacher($courrier, $fichier, Auth::id());
            } catch (Throwable $e) {
                report($e);
                $echecs++;
            }
        }

        return $echecs;
    }
}
