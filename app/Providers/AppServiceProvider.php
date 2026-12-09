<?php

namespace App\Providers;

use App\Listeners\EnregistrerDerniereConnexion;
use App\Models\Courrier;
use App\Models\DossierClassement;
use App\Models\PieceJointe;
use App\Models\TentativeConnexion;
use App\Models\User;
use App\Services\ChiffrementFichiers;
use App\Services\SauvegardeLocale;
use App\Services\StockageChiffre;
use App\Services\TentativesConnexion;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Events\Login;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Foundation\Console\ServeCommand;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use League\Flysystem\Filesystem;
use League\Flysystem\Local\LocalFilesystemAdapter;
use League\Flysystem\UnixVisibility\PortableVisibilityConverter;
use Livewire\Livewire;

class AppServiceProvider extends ServiceProvider
{
    /** Enregistre les services de l'application. */
    public function register(): void
    {
        $this->app->singleton(ChiffrementFichiers::class, fn () => ChiffrementFichiers::depuisConfiguration());
    }

    /**
     * Journalise les requêtes web de 3 secondes ou plus, et les requêtes SQL d'une seconde ou plus, sauf en console et en test.
     */
    private function journaliserLesLenteurs(): void
    {
        if ($this->app->runningInConsole() || ! defined('LARAVEL_START')) {
            return;
        }

        $requetesSql = 0;

        DB::listen(function ($requete) use (&$requetesSql) {
            $requetesSql++;

            if ($requete->time >= 1000) {
                Log::warning('Requête SQL lente', ['ms' => (int) $requete->time, 'sql' => Str::limit($requete->sql, 200), 'adresse' => request()->path()]);
            }
        });

        $this->app->terminating(function () use (&$requetesSql) {
            $ms = (int) ((microtime(true) - LARAVEL_START) * 1000);

            if ($ms >= 3000) {
                Log::warning('Requête web lente', [
                    'ms' => $ms,
                    'methode' => request()->method(),
                    'adresse' => request()->path(),
                    'utilisateur' => auth()->id(),
                    'requetes_sql' => $requetesSql,
                    'memoire_mo' => (int) (memory_get_peak_usage(true) / 1048576),
                ]);
            }
        });
    }

    /** Démarre les services de l'application. */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->garantirLesFichiersTemporaires();
        $this->journaliserLesLenteurs();

        // Déclare l'emplacement des composants Livewire de GEC.
        Livewire::addLocation(classNamespace: 'App\\Livewire\\Backend');

        // Déclare l'emplacement des vues des composants Livewire de GEC.
        View::addNamespace('frontend', resource_path('views/livewire/frontend'));

        // Enregistre la dernière connexion.
        Event::listen(Login::class, EnregistrerDerniereConnexion::class);

        // Journalise les connexions réussies.
        Event::listen(Login::class, fn (Login $e) => app(TentativesConnexion::class)
            ->enregistrer($e->user->email, TentativeConnexion::REUSSIE, null, $e->user->id));

        // Une connexion normale lève l'accès limité à un courrier (le lien d'e-mail le rouvre juste après la sienne).
        Event::listen(Login::class, fn () => \App\Services\AccesRestreint::fermer());

        $this->limiterLAccesRestreintDansLivewire();

        $this->declarerLeDisqueChiffre();

        $this->tenirLaCopieDuPcAJour();

        $this->servirLesAssetsCompilesAuxVisiteurs();
    }

    // Met à jour la copie de secours sur le PC dans les secondes qui suivent chaque changement de dossier, courrier ou pièce jointe.
    private function tenirLaCopieDuPcAJour(): void
    {
        $signaler = fn () => SauvegardeLocale::signalerChangement();

        foreach ([DossierClassement::class, Courrier::class, PieceJointe::class] as $modele) {
            $modele::saved($signaler);
            $modele::deleted($signaler);
        }

        DossierClassement::restored($signaler);
        Courrier::restored($signaler);

        // Met à jour la copie personnelle quand le mot de passe de sauvegarde, l'activation ou l'accès changent, pas à chaque enregistrement d'un compte.
        User::saved(function (User $user) use ($signaler) {
            if ($user->wasChanged(['mot_de_passe_sauvegarde', 'actif', 'name', 'profil_id', 'service_id', 'niveau_confidentialite'])) {
                $signaler();
            }
        });
        User::deleted($signaler);
    }

    // Accès limité à un courrier (lien d'e-mail ou de push sans être connecté) : seule la fiche de ce courrier
    // peut être rechargée par Livewire, et seules les actions du circuit permises (AccesRestreint::ACTIONS).
    // Contrôle côté serveur : cacher les boutons ne suffirait pas.
    private function limiterLAccesRestreintDansLivewire(): void
    {
        \Livewire\on('hydrate', function ($component) {
            if (! \App\Services\AccesRestreint::actif()) {
                return;
            }

            $autorise = $component instanceof \App\Livewire\Backend\ShowCourrier
                && (int) $component->courrierId === \App\Services\AccesRestreint::courrierId();

            abort_unless($autorise, 403, __('Accès limité à un seul courrier : connectez-vous à GEC.'));
        });

        \Livewire\on('call', function ($component, $methode) {
            if (\App\Services\AccesRestreint::actif() && ! \App\Services\AccesRestreint::methodeAutorisee((string) $methode)) {
                abort(403, __('Cette action demande de se connecter à GEC.'));
            }
        });
    }

    // Déclare les pilotes « s3-chiffre » et « local-chiffre » des disques de stockage, chiffrés par l'enveloppe de stockage.
    private function declarerLeDisqueChiffre(): void
    {
        // Disque du serveur : lisible par le groupe (copie nocturne vers le poste du bureau), jamais par les autres.
        Storage::extend('local-chiffre', function ($app, array $config) {
            $droits = PortableVisibilityConverter::fromArray([
                'file' => ['public' => 0640, 'private' => 0640],
                'dir' => ['public' => 0750, 'private' => 0750],
            ], 'private');
            $local = new LocalFilesystemAdapter(rtrim($config['racine'], '/\\').'/'.$config['bucket'], $droits);
            $chiffre = new StockageChiffre($local, $app->make(ChiffrementFichiers::class));

            return new FilesystemAdapter(new Filesystem($chiffre, ['directory_visibility' => 'private']), $chiffre, $config);
        });

        Storage::extend('s3-chiffre', function ($app, array $config) {
            $s3 = $app['filesystem']->createS3Driver($config);
            $chiffre = new StockageChiffre($s3->getAdapter(), $app->make(ChiffrementFichiers::class));

            return new FilesystemAdapter(
                new Filesystem($chiffre, Arr::only($config, ['directory_visibility', 'disable_asserts', 'retain_visibility', 'temporary_url', 'url', 'visibility'])),
                $chiffre,
                $config,
            );
        });
    }

    // Ignore le fichier de développement Vite pour tout hôte autre que celui de l'application, ou s'il est vide.
    private function servirLesAssetsCompilesAuxVisiteurs(): void
    {
        if (! $this->app->environment('local') || $this->app->runningInConsole()) {
            return;
        }

        $fichierHot = public_path('hot');
        $hotVide = is_file($fichierHot) && trim((string) file_get_contents($fichierHot)) === '';

        if ($hotVide || request()->getHost() !== parse_url((string) config('app.url'), PHP_URL_HOST)) {
            Vite::useHotFile(storage_path('framework/vite-hot-ignore'));
        }
    }

    /**
     * `php artisan serve` ne transmet pas TEMP ni TMP à PHP : sous Windows le dossier temporaire devient C:\Windows,
     * non inscriptible, et dompdf perd alors sans message les images des PDF (logo NSIA).
     */
    private function garantirLesFichiersTemporaires(): void
    {
        config(['dompdf.options.temp_dir' => storage_path('framework/cache')]);

        ServeCommand::$passthroughVariables = array_values(array_unique([...ServeCommand::$passthroughVariables, 'TEMP', 'TMP']));
    }

    /** Configure les comportements par défaut pour la production. */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        // Force le https pour les liens, redirections et ressources.
        URL::forceHttps((bool) config('app.force_https'));

        if (filled($proxies = config('app.trusted_proxies'))) {
            TrustProxies::at($proxies === '*' ? '*' : array_map('trim', explode(',', $proxies)));
        }

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
