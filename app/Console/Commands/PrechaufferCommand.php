<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use RuntimeException;

// Demande du 2026-12-02 (« optimize to be fast ») : la première visite d'une page après un redémarrage du serveur web ou
// un changement de vues prenait 3 à 5 s (compilation, et analyse antivirus sur un poste Windows), les suivantes 0,1 s.
// Cette commande charge d'avance le code dans la mémoire OPcache du PHP qui sert le site, en lui faisant exécuter
// bootstrap/opcache-prechauffage.php par FastCGI : la ligne de commande n'a pas accès à cette mémoire.
class PrechaufferCommand extends Command
{
    protected $signature = 'gec:prechauffer
        {--adresse= : Adresse FastCGI du PHP qui sert le site, sinon PRECHAUFFAGE_FASTCGI (ex. 127.0.0.1:9086 ou /run/php/php8.4-fpm.sock)}
        {--sans-vues : Ne recompile pas d\'abord les vues Blade}';

    protected $description = 'Charge le code dans la mémoire du serveur web, pour que la première visite soit aussi rapide que les suivantes';

    public function handle(): int
    {
        if (! $this->option('sans-vues')) {
            $this->call('view:cache');
        }

        $adresse = $this->option('adresse') ?: config('services.prechauffage.fastcgi');

        if (blank($adresse)) {
            $this->line('Aucune adresse FastCGI (PRECHAUFFAGE_FASTCGI) : rien d\'autre à préchauffer.');

            return self::SUCCESS;
        }

        $total = ['charges' => 0, 'deja' => 0, 'echecs' => 0];
        $interrompus = [];
        $debut = microtime(true);
        $libre = null;

        foreach ($this->lots() as $lot) {
            try {
                [$statut, $corps] = $this->appelerFastCgi($adresse, base_path('bootstrap/opcache-prechauffage.php'), 'dossier='.rawurlencode($lot));
            } catch (RuntimeException $e) {
                $this->error($e->getMessage());

                return self::FAILURE;
            }

            $bilan = json_decode($corps, true);

            if ($statut === 503 && ($bilan['erreur'] ?? null)) {
                $this->error('Préchauffage refusé par le serveur web : '.$bilan['erreur']);

                return self::FAILURE;
            }

            // Un fichier qui fait échouer la compilation n'arrête que son lot.
            if ($statut !== 200 || ! is_array($bilan) || isset($bilan['erreur'])) {
                $interrompus[] = $lot;

                continue;
            }

            foreach ($total as $cle => $valeur) {
                $total[$cle] = $valeur + $bilan[$cle];
            }
            $libre = $bilan['libre_mo'];

            if ($bilan['plein']) {
                $this->warn('Mémoire OPcache presque pleine : arrêt avant la fin. Augmenter opcache.memory_consumption.');

                break;
            }
        }

        $this->info(sprintf(
            '%d fichier(s) chargé(s), %d déjà en mémoire, %d ignoré(s), en %.1f s. Mémoire OPcache libre : %s Mo.',
            $total['charges'], $total['deja'], $total['echecs'], microtime(true) - $debut, $libre ?? '?',
        ));

        if ($interrompus !== []) {
            $this->warn('Lot(s) non chargé(s) entièrement : '.implode(', ', $interrompus));
        }

        return self::SUCCESS;
    }

    /** @return list<string> dossiers à charger, les plus utiles d'abord ; un lot par paquet Composer hors développement */
    private function lots(): array
    {
        $lots = ['storage/framework/views', 'bootstrap/cache', 'app', 'config', 'routes', 'vendor/composer'];
        $installes = json_decode((string) @file_get_contents(base_path('vendor/composer/installed.json')), true) ?: [];
        $developpement = array_flip($installes['dev-package-names'] ?? []);
        $paquets = [];

        foreach ($installes['packages'] ?? [] as $paquet) {
            $nom = (string) ($paquet['name'] ?? '');

            if ($nom !== '' && ! isset($developpement[$nom]) && is_dir(base_path('vendor/'.$nom))) {
                $paquets[] = $nom;
            }
        }

        // Le cœur de Laravel, Livewire, Flux et Symfony d'abord : ils servent à chaque page.
        $rang = fn (string $nom) => match (true) {
            $nom === 'laravel/framework' => 0,
            str_starts_with($nom, 'livewire/') => 1,
            str_starts_with($nom, 'symfony/') => 2,
            default => 3,
        };
        usort($paquets, fn ($a, $b) => [$rang($a), $a] <=> [$rang($b), $b]);

        return [...$lots, ...array_map(fn ($nom) => 'vendor/'.$nom, $paquets)];
    }

    /** @return array{0: int, 1: string} statut HTTP et corps de la réponse */
    private function appelerFastCgi(string $adresse, string $script, string $requete = ''): array
    {
        $cible = match (true) {
            str_contains($adresse, '://') => $adresse,
            str_starts_with($adresse, '/') => 'unix://'.$adresse,
            default => 'tcp://'.$adresse,
        };

        $flux = @stream_socket_client($cible, $code, $message, 5);

        if ($flux === false) {
            throw new RuntimeException("Serveur PHP injoignable à {$adresse} : {$message}");
        }

        // Le premier passage après un redémarrage peut durer quelques minutes.
        stream_set_timeout($flux, 900);

        $parametres = '';
        foreach ([
            'GATEWAY_INTERFACE' => 'CGI/1.1', 'REQUEST_METHOD' => 'GET', 'SCRIPT_FILENAME' => $script, 'SCRIPT_NAME' => '/'.basename($script),
            'REQUEST_URI' => '/'.basename($script).'?'.$requete, 'QUERY_STRING' => $requete, 'SERVER_PROTOCOL' => 'HTTP/1.1', 'SERVER_NAME' => 'localhost',
            'REMOTE_ADDR' => '127.0.0.1', 'DOCUMENT_ROOT' => dirname($script),
        ] as $nom => $valeur) {
            $parametres .= $this->longueur(strlen($nom)).$this->longueur(strlen($valeur)).$nom.$valeur;
        }

        // BEGIN_REQUEST (rôle « responder »), PARAMS, PARAMS vide, STDIN vide.
        fwrite($flux, $this->enregistrement(1, pack('nCx5', 1, 0)).$this->enregistrement(4, $parametres)
            .$this->enregistrement(4, '').$this->enregistrement(5, ''));

        $sortie = '';
        while (! feof($flux)) {
            $entete = fread($flux, 8);

            if ($entete === false || strlen($entete) < 8) {
                break;
            }

            $e = unpack('Cversion/Ctype/nid/nlongueur/Cbourrage/Creserve', $entete);
            $contenu = $e['longueur'] > 0 ? (string) stream_get_contents($flux, $e['longueur']) : '';

            if ($e['bourrage'] > 0) {
                fread($flux, $e['bourrage']);
            }

            if ($e['type'] === 6) {
                $sortie .= $contenu;
            } elseif ($e['type'] === 3) {
                break;
            }
        }

        $delai = stream_get_meta_data($flux)['timed_out'];
        fclose($flux);

        if ($delai) {
            throw new RuntimeException('Le serveur PHP n\'a pas répondu à temps.');
        }

        [$entetes, $corps] = array_pad(explode("\r\n\r\n", $sortie, 2), 2, '');
        $statut = preg_match('/^Status:\s*(\d{3})/mi', $entetes, $m) ? (int) $m[1] : 200;

        return [$statut, $corps];
    }

    private function enregistrement(int $type, string $contenu): string
    {
        $bourrage = (8 - strlen($contenu) % 8) % 8;

        return pack('CCnnCC', 1, $type, 1, strlen($contenu), $bourrage, 0).$contenu.str_repeat("\0", $bourrage);
    }

    private function longueur(int $n): string
    {
        return $n < 128 ? chr($n) : pack('N', $n | 0x80000000);
    }
}
