<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use RuntimeException;

// Mode démonstration (formation) ou production de GEC, choisi par un administrateur (demande du 2026-11-25).
// Le mode démo travaille dans SES PROPRES base de données et espace de stockage (config/gec.php) : les faux courriers
// de la formation ne se mélangent jamais aux vrais. Les e-mails ne partent pas (journal), le push et le temps réel
// sont coupés. Le mode est gardé dans un petit fichier lu à chaque démarrage (page, worker, planificateur) ;
// absent ou illisible = production. Ignoré pendant les tests automatiques.
class ModeGec
{
    public const PRODUCTION = 'production';

    public const DEMO = 'demo';

    private static ?bool $demo = null;

    public static function demo(): bool
    {
        if (self::$demo !== null) {
            return self::$demo;
        }

        $fichier = (string) config('gec.mode_fichier');
        $contenu = is_file($fichier) ? json_decode((string) file_get_contents($fichier), true) : null;

        return self::$demo = (is_array($contenu) ? ($contenu['mode'] ?? null) : null) === self::DEMO;
    }

    public static function mode(): string
    {
        return self::demo() ? self::DEMO : self::PRODUCTION;
    }

    // Appelé au démarrage de l'application : en mode démo, redirige tout vers la base et le stockage de la démo.
    public static function appliquer(): void
    {
        if (app()->runningUnitTests() || ! self::demo()) {
            return;
        }

        self::appliquerDemo();
    }

    // Réglages du mode démo. Garde le nom de la vraie base avant de le remplacer (pour les vérifications de sécurité).
    public static function appliquerDemo(): void
    {
        $connexion = (string) config('database.default');

        if (config('gec.base_production') === null) {
            config([
                'gec.base_production' => config("database.connections.{$connexion}.database"),
                'gec.bucket_production' => config('filesystems.disks.s3.bucket'),
            ]);
        }

        config([
            "database.connections.{$connexion}.database" => config('gec.demo.database'),
            'filesystems.disks.s3.bucket' => config('gec.demo.bucket'),
            'filesystems.disks.s3_backup.bucket' => config('gec.demo.bucket_sauvegarde'),
            // Aucun e-mail réel : ils sont écrits dans le journal, visibles de l'administrateur.
            'mail.default' => 'log',
            // Pas de temps réel : les identifiants d'utilisateurs de la démo recoupent ceux de la production.
            'broadcasting.default' => 'null',
        ]);

        DB::purge($connexion);
        Storage::forgetDisk(['s3', 's3_backup']);
    }

    // Refuse toute opération destructrice qui ne viserait pas, sans aucun doute, la base et le stockage de la démo.
    public static function verifierQueLaDemoEstVisee(): void
    {
        $connexion = (string) config('database.default');
        $base = DB::connection($connexion)->getDatabaseName();
        $production = config('gec.base_production');

        throw_unless(
            $base === config('gec.demo.database')
            && $production !== null && $base !== $production
            && str_contains($base, 'demo')
            && config('filesystems.disks.s3.bucket') === config('gec.demo.bucket')
            && config('filesystems.disks.s3.bucket') !== config('gec.bucket_production')
            && config('mail.default') === 'log',
            RuntimeException::class,
            'Opération refusée : la base ou le stockage visé n\'est pas celui de la démonstration.',
        );
    }

    // La démo est prête quand sa base existe et contient des comptes.
    public static function demoInstallee(): bool
    {
        try {
            $connexion = (string) config('database.default');
            $existe = DB::connection($connexion)->selectOne(
                'select count(*) as n from information_schema.tables where table_schema = ? and table_name = ?',
                [config('gec.demo.database'), 'users'],
            );

            return $existe && (int) $existe->n > 0
                && (int) DB::connection($connexion)->selectOne('select count(*) as n from `'.config('gec.demo.database').'`.users')->n > 0;
        } catch (\Throwable) {
            return false;
        }
    }

    // Change de mode pour tout le monde. Les workers sont relancés (ils lisent le mode au démarrage) et
    // chacun doit se reconnecter, la démo ayant ses propres comptes et sessions.
    public static function basculer(string $mode, ?User $par = null): void
    {
        if (! in_array($mode, [self::PRODUCTION, self::DEMO], true)) {
            throw new InvalidArgumentException("Mode inconnu : {$mode}");
        }

        if ($mode === self::DEMO && ! self::demoInstallee()) {
            throw new RuntimeException('La démonstration n\'est pas installée : lancez « php artisan gec:demo:installer ».');
        }

        // Le signal d'arrêt des workers se range dans le cache du mode ACTUEL, que les workers en cours lisent encore.
        Artisan::call('queue:restart');

        $fichier = (string) config('gec.mode_fichier');
        @mkdir(dirname($fichier), 0777, true);
        file_put_contents($fichier, json_encode([
            'mode' => $mode,
            'par' => $par?->email,
            'le' => now()->toIso8601String(),
        ]), LOCK_EX);
        self::$demo = null;

        Log::info("Mode GEC : {$mode}", ['par' => $par?->email]);
    }

    // Pour les tests.
    public static function oublier(): void
    {
        self::$demo = null;
    }
}
