<?php

use App\Http\Middleware\DeconnecterCompteDesactive;
use App\Http\Middleware\EntetesSecurite;
use App\Http\Middleware\ExigerMotDePasseAJour;
use App\Http\Middleware\ForcerHttps;
use App\Http\Middleware\SetLocale;
use App\Jobs\ArchiverCourriersTraitesJob;
use App\Jobs\CalculerOccupationStockageJob;
use App\Jobs\ConvertirArchivesPdfaJob;
use App\Jobs\PreparerApercusManquantsJob;
use App\Jobs\RecalculerConservationJob;
use App\Jobs\RefreshDashboardStatsJob;
use App\Jobs\RefreshStatistiquesJob;
use App\Jobs\SauvegarderDocumentsLocalementJob;
use App\Jobs\SendMailAlertJob;
use App\Jobs\VerifierIntegriteFichiersJob;
use App\Models\OccupationStockage;
use App\Services\EtatSysteme;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Ajoute les middlewares de langue, de renouvellement du mot de passe, de déconnexion des comptes désactivés, de limitation de débit et de session unique après un changement de mot de passe.
        // LimiterAccesRestreint : un lien d'e-mail ouvert sans être connecté ne donne accès qu'à son courrier.
        $middleware->web(append: [SetLocale::class, AuthenticateSession::class, DeconnecterCompteDesactive::class, \App\Http\Middleware\LimiterAccesRestreint::class, ExigerMotDePasseAJour::class, ThrottleRequests::using('web')]);

        // Limite les hôtes acceptés à celui de l'application et ses sous-domaines, pour qu'un hôte inventé ne fabrique pas de liens vers un autre site.
        $middleware->trustHosts();

        // Impose le https et ajoute les en-têtes de sécurité sur toutes les routes.
        $middleware->append([ForcerHttps::class, EntetesSecurite::class]);
    })
    ->withSchedule(function (Schedule $schedule): void {
        // Déclare les tâches planifiées, qui exigent un vrai cron ou la commande de planification pour se déclencher.
        $schedule->job(new ArchiverCourriersTraitesJob)
            ->everyFifteenMinutes()
            ->name('archiver-courriers-traites')
            ->withoutOverlapping();

        // Envoie toutes les heures les alertes de retard et les relances.
        $schedule->job(new SendMailAlertJob)
            ->hourly()
            ->name('alertes-sla')
            ->withoutOverlapping();

        // Recalcule le délai moyen de traitement du tableau de bord.
        $schedule->job(new RefreshDashboardStatsJob)
            ->everyFifteenMinutes()
            ->name('statistiques-tableau-de-bord')
            ->withoutOverlapping();

        // Recalcule les chiffres de la page des statistiques.
        $schedule->job(new RefreshStatistiquesJob)
            ->everyFifteenMinutes()
            ->name('statistiques-page')
            ->withoutOverlapping();

        // Lance les contrôles d'archivage : intégrité chaque nuit, échéances chaque nuit et copies PDF/A chaque heure.
        $schedule->job(new VerifierIntegriteFichiersJob)
            ->dailyAt('02:00')
            ->name('integrite-fichiers')
            ->withoutOverlapping();

        $schedule->job(new RecalculerConservationJob)
            ->dailyAt('03:00')
            ->name('conservation-archives')
            ->withoutOverlapping();

        // Rattrape une tâche de nuit manquée si le dernier passage date de plus de 26 heures.
        $enRetard = fn (string $cle) => fn () => ($dernier = Cache::get($cle)) === null
            || Carbon::parse($dernier)->lt(now()->subHours(26));

        $schedule->job(new VerifierIntegriteFichiersJob)
            ->hourlyAt(30)
            ->when($enRetard(VerifierIntegriteFichiersJob::CLE_DERNIERE_VERIFICATION))
            ->name('integrite-fichiers-rattrapage')
            ->withoutOverlapping();

        $schedule->job(new RecalculerConservationJob)
            ->hourlyAt(30)
            ->when($enRetard(RecalculerConservationJob::CLE_DERNIER_PASSAGE))
            ->name('conservation-archives-rattrapage')
            ->withoutOverlapping();

        $schedule->job(new ConvertirArchivesPdfaJob)
            ->hourly()
            ->name('archives-pdfa')
            ->withoutOverlapping();

        // Calcule chaque nuit l'occupation du stockage, avec le même rattrapage.
        $schedule->job(new CalculerOccupationStockageJob)
            ->dailyAt('04:00')
            ->name('occupation-stockage')
            ->withoutOverlapping();

        $schedule->job(new CalculerOccupationStockageJob)
            ->hourlyAt(45)
            ->when(fn () => ! OccupationStockage::where('calcule_le', '>', now()->subHours(26))->exists())
            ->name('occupation-stockage-rattrapage')
            ->withoutOverlapping();

        // Prépare par lots les pages d'aperçu des anciens documents.
        $schedule->job(new PreparerApercusManquantsJob)
            ->hourlyAt(15)
            ->when(fn () => (bool) config('services.archivage.apercu_auto'))
            ->name('apercus-securises')
            ->withoutOverlapping();

        // Synchronise chaque heure la copie de secours sur le PC, une fois configurée.
        $schedule->job(new SauvegarderDocumentsLocalementJob)
            ->hourlyAt(50)
            ->name('sauvegarde-locale')
            ->withoutOverlapping();

        // Recharge le code dans la mémoire du serveur web après un redémarrage ou un changement de vues ; presque
        // instantané quand tout y est déjà. Seulement là où PRECHAUFFAGE_FASTCGI est renseigné.
        $schedule->command('gec:prechauffer --sans-vues')
            ->everyTenMinutes()
            ->when(fn () => filled(config('services.prechauffage.fastcgi')))
            ->name('prechauffage-opcache')
            ->withoutOverlapping()
            ->runInBackground();

        // Fait battre le planificateur, pour signaler son arrêt dans la page de sécurité et le bandeau administrateur.
        $schedule->call(fn () => Cache::forever(EtatSysteme::CLE_BATTEMENT, now()->toIso8601String()))
            ->everyMinute()
            ->name('battement-planificateur');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Alimente le « Moniteur d'erreurs » : réponses 4xx/5xx du web, et exceptions des commandes et des files.
        $exceptions->respond(function (\Symfony\Component\HttpFoundation\Response $reponse, Throwable $e, Request $requete) {
            \App\Models\JournalErreur::enregistrer($e, $requete, $reponse->getStatusCode());

            return $reponse;
        });
        $exceptions->report(function (Throwable $e) {
            // Ignore les commandes inconnues (ex. l'extension de l'éditeur qui appelle ide-helper).
            if (app()->runningInConsole() && ! app()->runningUnitTests()
                && ! $e instanceof \Symfony\Component\Console\Exception\CommandNotFoundException) {
                \App\Models\JournalErreur::enregistrer($e);
            }
        });

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
