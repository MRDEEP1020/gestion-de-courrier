<?php

// Exécuté par un worker PHP-FPM ou php-cgi, appelé directement par « php artisan gec:prechauffer » (jamais par le web :
// ce fichier est hors de public/). Charge un lot de code de l'application (?dossier=…) dans la mémoire partagée d'OPcache,
// commune à tous les workers : la première visite après un redémarrage ou un changement de vues ne paie plus la
// compilation de chaque fichier PHP, ni, sur un poste Windows, son analyse antivirus (mesuré le 2026-12-02 : 3-5 s → 0,1 s).
// Un lot par appel : si un fichier fait échouer la compilation (classe déclarée deux fois…), seul ce lot s'arrête.

header('Content-Type: application/json');

$etat = function_exists('opcache_get_status') ? @opcache_get_status(false) : false;

if (PHP_SAPI === 'cli' || ! is_array($etat) || ! ($etat['opcache_enabled'] ?? false)) {
    http_response_code(503);
    echo json_encode(['erreur' => 'OPcache inactif dans ce PHP']);

    return;
}

$racine = realpath(dirname(__DIR__));
$dossier = realpath($racine.DIRECTORY_SEPARATOR.(string) ($_GET['dossier'] ?? ''));
$autorises = array_map(fn ($d) => $racine.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $d), ['storage/framework/views', 'bootstrap/cache', 'app', 'config', 'routes', 'vendor']);

// Seulement les dossiers de code de l'application.
$permis = $dossier !== false && array_filter($autorises, fn ($a) => $dossier === $a || str_starts_with($dossier, $a.DIRECTORY_SEPARATOR)) !== [];
if (! $permis || ! is_dir($dossier)) {
    http_response_code(400);
    echo json_encode(['erreur' => 'Dossier non autorisé']);

    return;
}

set_time_limit(0);
ignore_user_abort(true);

$debut = microtime(true);
// Garde une marge : OPcache plein se viderait entièrement au lieu de simplement refuser de nouveaux fichiers.
$marge = 48 * 1024 * 1024;
// Dossiers de tests et de documentation, jamais chargés par l'application ; « generated/8.x » (thecodingmachine/safe) :
// mêmes fonctions déclarées une fois par version de PHP, seule celle du PHP en cours est chargée.
$ignores = '#[\\\\/](tests?|Tests?|docs?|stubs?|fixtures?|examples?|benchmarks?)[\\\\/]|[\\\\/]generated[\\\\/]\d+\.\d+[\\\\/]#';

$charges = $deja = $echecs = 0;
$plein = false;
$fichiers = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dossier, FilesystemIterator::SKIP_DOTS));

foreach ($fichiers as $fichier) {
    // Chemin réel : le même fichier ne doit jamais être compilé deux fois sous deux écritures (classe déjà déclarée).
    $chemin = $fichier->getRealPath();

    if ($chemin === false || ! str_ends_with($chemin, '.php') || preg_match($ignores, substr($chemin, strlen($racine)))) {
        continue;
    }

    if (opcache_is_script_cached($chemin)) {
        $deja++;

        continue;
    }

    if (($charges + $echecs) % 50 === 0 && opcache_get_status(false)['memory_usage']['free_memory'] < $marge) {
        $plein = true;

        break;
    }

    try {
        @opcache_compile_file($chemin) ? $charges++ : $echecs++;
    } catch (Throwable) {
        $echecs++;
    }
}

echo json_encode([
    'charges' => $charges,
    'deja' => $deja,
    'echecs' => $echecs,
    'plein' => $plein,
    'secondes' => round(microtime(true) - $debut, 1),
    'libre_mo' => (int) round(opcache_get_status(false)['memory_usage']['free_memory'] / 1048576),
]);
