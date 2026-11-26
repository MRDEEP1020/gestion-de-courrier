<?php

namespace App\Console\Commands;

use Dotenv\Dotenv;
use Illuminate\Console\Command;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\DB;
use Throwable;

// Change une clé sans rien perdre : la nouvelle chiffre ce qui s'écrit ensuite, l'ancienne reste lisible.
class RotationCleCommand extends Command
{
    protected $signature = 'gec:rotation-cle {cle : « fichiers » (GEC_FICHIERS_CLE) ou « application » (APP_KEY)}';

    protected $description = 'Audit sécurité - remplace une clé de chiffrement en gardant l\'ancienne en lecture seule';

    // Liste les colonnes chiffrées avec la clé de l'application.
    private const COLONNES_CHIFFREES = [
        'users' => ['mot_de_passe_sauvegarde'],
    ];

    public function handle(): int
    {
        $fichier = $this->laravel->environmentFilePath();

        if (! is_file($fichier)) {
            $this->error('Fichier .env introuvable.');

            return self::FAILURE;
        }

        $contenu = (string) file_get_contents($fichier);
        $valeurs = Dotenv::parse($contenu);

        return match ($this->argument('cle')) {
            'fichiers' => $this->tournerCleFichiers($fichier, $contenu, $valeurs),
            'application' => $this->tournerCleApplication($fichier, $contenu, $valeurs),
            default => $this->refuser('Clé inconnue : « fichiers » ou « application ».'),
        };
    }

    /**
     * @param  array<string, string|null>  $valeurs
     */
    private function tournerCleFichiers(string $fichier, string $contenu, array $valeurs): int
    {
        $actuelle = trim((string) ($valeurs['GEC_FICHIERS_CLE'] ?? ''));

        if ($actuelle === '') {
            return $this->refuser('Aucune clé de fichiers à remplacer : créez-la avec php artisan gec:cle-fichiers.');
        }

        $idActuel = (int) ($valeurs['GEC_FICHIERS_CLE_ID'] ?? 1) ?: 1;
        $precedentes = array_values(array_filter(array_map('trim', explode(',', (string) ($valeurs['GEC_FICHIERS_CLES_PRECEDENTES'] ?? '')))));
        $ids = [$idActuel, ...array_map(fn (string $entree) => (int) strstr($entree, '=', true), $precedentes)];
        $nouvelId = max($ids) + 1;

        // Garde l'identifiant sur un octet, comme dans l'en-tête de chaque fichier.
        if ($nouvelId > 255) {
            return $this->refuser('255 clés déjà utilisées : retirez d\'abord les anciennes clés dont plus aucun fichier ne dépend.');
        }

        $contenu = $this->ecrire($contenu, 'GEC_FICHIERS_CLES_PRECEDENTES', '"'.implode(',', [...$precedentes, "{$idActuel}={$actuelle}"]).'"');
        $contenu = $this->ecrire($contenu, 'GEC_FICHIERS_CLE_ID', (string) $nouvelId);
        $contenu = $this->ecrire($contenu, 'GEC_FICHIERS_CLE', 'base64:'.base64_encode(random_bytes(32)));
        file_put_contents($fichier, $contenu);

        $this->info("Nouvelle clé de fichiers n°{$nouvelId} créée dans .env ; l'ancienne (n°{$idActuel}) est gardée en lecture seule.");
        $this->etapesCommunes();
        $this->line('  3. Sécurité & Audit › Système › « Chiffrer les fichiers existants » : rechiffre les fichiers avec la nouvelle clé.');
        $this->line("  4. Quand le bilan n'indique aucun échec, retirer « {$idActuel}=… » de GEC_FICHIERS_CLES_PRECEDENTES (et de la copie hors serveur).");
        $this->warn('Recopiez la nouvelle clé en lieu sûr, hors du serveur, à côté de l\'ancienne.');

        return self::SUCCESS;
    }

    /**
     * @param  array<string, string|null>  $valeurs
     */
    private function tournerCleApplication(string $fichier, string $contenu, array $valeurs): int
    {
        $actuelle = trim((string) ($valeurs['APP_KEY'] ?? ''));

        if ($actuelle === '') {
            return $this->refuser('Aucune APP_KEY à remplacer : créez-la avec php artisan key:generate.');
        }

        // Déchiffre avec la clé chargée par ce processus, pas avec une configuration en cache périmée.
        if ($actuelle !== config('app.key')) {
            return $this->refuser('APP_KEY du .env différente de la configuration chargée (cache ?) : lancez php artisan config:clear puis recommencez.');
        }

        $chiffrement = config('app.cipher');
        $brute = Encrypter::generateKey($chiffrement);
        $precedentes = array_values(array_filter(array_map('trim', explode(',', (string) ($valeurs['APP_PREVIOUS_KEYS'] ?? '')))));

        $contenu = $this->ecrire($contenu, 'APP_PREVIOUS_KEYS', '"'.implode(',', [$actuelle, ...$precedentes]).'"');
        $contenu = $this->ecrire($contenu, 'APP_KEY', 'base64:'.base64_encode($brute));
        file_put_contents($fichier, $contenu);

        $nouvelle = new Encrypter($brute, $chiffrement);
        $actuel = app('encrypter');

        try {
            $rechiffrees = DB::transaction(function () use ($nouvelle, $actuel) {
                $total = 0;

                foreach (self::COLONNES_CHIFFREES as $table => $colonnes) {
                    foreach ($colonnes as $colonne) {
                        foreach (DB::table($table)->whereNotNull($colonne)->get(['id', $colonne]) as $ligne) {
                            DB::table($table)->where('id', $ligne->id)->update([
                                $colonne => $nouvelle->encrypt($actuel->decrypt($ligne->{$colonne}, false), false),
                            ]);
                            $total++;
                        }
                    }
                }

                return $total;
            });
        } catch (Throwable $e) {
            // Lit encore les colonnes restées sous l'ancienne clé, citée comme précédente.
            $this->error('Rechiffrement des colonnes interrompu, rien n\'a été modifié en base : '.$e->getMessage());
            $this->line('Relancez la commande une fois le problème réglé (la clé précédente reste dans APP_PREVIOUS_KEYS).');

            return self::FAILURE;
        }

        $this->info("Nouvelle APP_KEY créée dans .env ; l'ancienne est gardée dans APP_PREVIOUS_KEYS. {$rechiffrees} valeur(s) chiffrée(s) en base rechiffrée(s).");
        $this->etapesCommunes();
        $this->line('  3. Après la durée de « Rester connecté » (au plus quelques semaines), retirer l\'ancienne clé de APP_PREVIOUS_KEYS : les sessions encore ouvertes avec elle devront se reconnecter.');

        return self::SUCCESS;
    }

    private function etapesCommunes(): void
    {
        $this->line('Étapes suivantes :');
        $this->line('  1. php artisan config:cache (si la configuration est en cache, sinon config:clear).');
        $this->line('  2. php artisan queue:restart (les workers relisent la nouvelle clé).');
    }

    private function refuser(string $message): int
    {
        $this->error($message);

        return self::FAILURE;
    }

    // Remplace la ligne NOM=… ou l'ajoute en fin de fichier.
    private function ecrire(string $contenu, string $nom, string $valeur): string
    {
        $ligne = "{$nom}={$valeur}";
        $motif = '/^'.preg_quote($nom, '/').'=.*$/m';

        return preg_match($motif, $contenu) === 1
            ? preg_replace_callback($motif, fn () => $ligne, $contenu)
            : rtrim($contenu)."\n".$ligne."\n";
    }
}
