<?php

namespace App\Livewire\Backend;

use App\Jobs\ProcessBrouillonOcr;
use App\Jobs\ProcessDocumentOcr;
use App\Models\Courrier;
use App\Models\CourrierBrouillon;
use App\Models\JournalErreur;
use Flux\Flux;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

// Page d'administration qui liste les exceptions et erreurs HTTP de la plateforme.
#[Title("Moniteur d'erreurs")]
class MoniteurErreurs extends Component
{
    use WithPagination;

    #[Url]
    public string $recherche = '';

    // '' = tous, 'serveur' = 5xx, 'client' = 4xx.
    #[Url]
    public string $niveau = '';

    public ?int $detailId = null;

    // Résultat de la dernière action de maintenance, affiché sous les boutons.
    public string $resultatMaintenance = '';

    // Actions de maintenance autorisées : clé => [libellé, commandes artisan]. Rien d'autre ne peut être lancé.
    public const MAINTENANCE = [
        'caches' => ['Vider les caches', ['config:clear', 'route:clear', 'view:clear', 'event:clear']],
        'vues' => ['Recompiler les vues', ['view:clear', 'view:cache']],
        'optimiser' => ['Optimiser pour la production', ['optimize']],
        'donnees' => ['Vider le cache des données', ['cache:clear']],
        'workers' => ['Redémarrer les workers', ['queue:restart']],
        'ocr' => ['Lancer les OCR en attente', []],
        'relancer' => ['Relancer les tâches en échec', ['queue:retry' => ['id' => ['all']]]],
        'purger' => ['Supprimer les tâches en échec', ['queue:flush']],
    ];

    public function mount(): void
    {
        abort_unless(Auth::user()?->hasPrivilege('administration.erreurs'), 403);

        // Ouvrir la page vaut lecture : la pastille du menu retombe à zéro.
        JournalErreur::whereNull('vu_le')->update(['vu_le' => now()]);
    }

    public function updatedRecherche(): void
    {
        $this->resetPage();
    }

    public function updatedNiveau(): void
    {
        $this->resetPage();
    }

    public function voir(int $id): void
    {
        $this->detailId = $id;
        $this->modal('detail-erreur')->show();
    }

    public function vider(): void
    {
        abort_unless(Auth::user()?->hasPrivilege('administration.erreurs'), 403);

        JournalErreur::query()->delete();
        $this->detailId = null;
        $this->resetPage();
        unset($this->chiffres);
    }

    public function peutMaintenir(): bool
    {
        return (bool) Auth::user()?->hasPrivilege('administration.maintenance');
    }

    // Lance une action de maintenance de la liste blanche, depuis l'interface (utile en ligne, sans terminal).
    public function maintenance(string $action): void
    {
        abort_unless($this->peutMaintenir() && isset(self::MAINTENANCE[$action]), 403);

        // La configuration en cache n'a de sens qu'en production : en local, elle ferait ignorer les réglages des tests.
        if ($action === 'optimiser' && ! app()->isProduction()) {
            $this->resultatMaintenance = __('« Optimiser » est réservé au serveur en ligne (APP_ENV=production).');

            return;
        }

        [$libelle, $commandes] = self::MAINTENANCE[$action];
        $sortie = [];

        if ($action === 'ocr') {
            $sortie[] = $this->lancerOcrEnAttente();
        }

        foreach ($commandes as $commande => $arguments) {
            if (is_int($commande)) {
                [$commande, $arguments] = [$arguments, []];
            }

            try {
                Artisan::call($commande, $arguments);
                $sortie[] = '$ php artisan '.$commande."\n".trim(Artisan::output());
            } catch (\Throwable $e) {
                $sortie[] = '$ php artisan '.$commande."\n".__('Échec : :m', ['m' => $e->getMessage()]);
            }
        }

        Log::notice('Maintenance lancée depuis le moniteur d\'erreurs', ['action' => $action, 'utilisateur' => Auth::id()]);

        $this->resultatMaintenance = implode("\n\n", $sortie);
        unset($this->tachesEnEchec);
        Flux::toast(variant: 'success', text: __(':action : terminé.', ['action' => __($libelle)]));
    }

    // Documents dont l'OCR n'a jamais tourné, a échoué, ou est resté « en cours » plus de 30 minutes (worker arrêté).
    // Un échec de qualité (scan illisible) n'est pas relancé : il échouerait de nouveau.
    private function requeteOcrEnAttente(string $modele)
    {
        return $modele::query()
            ->whereNotNull('fichier_path')
            ->where(fn ($q) => $q->whereIn('ocr_statut', ['non_traite', 'echec'])
                ->orWhere(fn ($q) => $q->where('ocr_statut', 'en_cours')->where('updated_at', '<', now()->subMinutes(30))));
    }

    private function lancerOcrEnAttente(): string
    {
        $courriers = $this->requeteOcrEnAttente(Courrier::class)->get();
        $brouillons = $this->requeteOcrEnAttente(CourrierBrouillon::class)->get();

        $courriers->each(fn ($c) => ProcessDocumentOcr::dispatch($c)->onQueue('ocr'));
        $brouillons->each(fn ($b) => ProcessBrouillonOcr::dispatch($b)->onQueue('ocr'));

        unset($this->ocrEnAttente);

        return __(':c courrier(s) et :b document(s) scanné(s) remis dans la file « ocr ». Ils seront traités par le worker.', ['c' => $courriers->count(), 'b' => $brouillons->count()]);
    }

    #[Computed]
    public function ocrEnAttente(): int
    {
        return $this->requeteOcrEnAttente(Courrier::class)->count() + $this->requeteOcrEnAttente(CourrierBrouillon::class)->count();
    }

    #[Computed]
    public function tachesEnEchec(): int
    {
        return DB::table('failed_jobs')->count();
    }

    #[Computed]
    public function chiffres(): array
    {
        return [
            'total' => JournalErreur::count(),
            'aujourdhui' => JournalErreur::where('created_at', '>=', today())->count(),
            'serveur' => JournalErreur::where('code', '>=', 500)->count(),
            'client' => JournalErreur::whereBetween('code', [400, 499])->count(),
        ];
    }

    #[Computed]
    public function erreurs()
    {
        return JournalErreur::query()
            ->when($this->niveau === 'serveur', fn ($q) => $q->where('code', '>=', 500))
            ->when($this->niveau === 'client', fn ($q) => $q->whereBetween('code', [400, 499]))
            ->when(trim($this->recherche) !== '', function ($q) {
                $mot = '%'.addcslashes(trim($this->recherche), '%_\\').'%';
                $q->where(fn ($w) => $w->where('message', 'like', $mot)->orWhere('exception', 'like', $mot)->orWhere('url', 'like', $mot));
            })
            ->latest('created_at')->latest('id')
            ->paginate(15);
    }

    #[Computed]
    public function detail(): ?JournalErreur
    {
        return $this->detailId ? JournalErreur::with('utilisateur')->find($this->detailId) : null;
    }

    public function render()
    {
        return view('frontend::moniteurErreurs');
    }
}
