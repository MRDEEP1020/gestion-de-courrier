<?php

namespace App\Services;

use App\Models\Courrier;
use App\Models\CourrierHistorique;
use App\Models\EmpreinteFichier;
use App\Models\PieceJointe;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\FilesystemException;

// Scelle l'empreinte des fichiers archivés puis la revérifie, toujours depuis une tâche en arrière-plan.
class IntegriteFichiers
{
    // Traite un contenu indéchiffrable comme ne correspondant à aucune empreinte.
    private const ILLISIBLE = '';

    // Calcule l'empreinte SHA-256 en flux, ou rien si le fichier est absent du stockage.
    public function empreinteDe(string $chemin): ?string
    {
        $disque = Storage::disk('s3');

        if (! $disque->exists($chemin)) {
            return null;
        }

        $flux = $disque->readStream($chemin);
        $contexte = hash_init('sha256');
        hash_update_stream($contexte, $flux);

        if (is_resource($flux)) {
            fclose($flux);
        }

        return hash_final($contexte);
    }

    // Scelle l'empreinte d'un fichier, ou vérifie qu'un fichier déplacé a gardé le même contenu, sans fausse alerte.
    public function sceller(string $type, int $id, string $chemin, bool $remplacement = false): ?EmpreinteFichier
    {
        $existante = EmpreinteFichier::where('fichier_type', $type)->where('fichier_id', $id)->first();

        try {
            $empreinte = $this->empreinteDe($chemin);
        } catch (FilesystemException $e) {
            // Ne lève pas d'alerte si le stockage est injoignable, la vérification quotidienne reprendra.
            Log::warning('Empreinte non scellée : stockage injoignable', compact('type', 'id', 'chemin') + ['erreur' => $e->getMessage()]);

            return null;
        } catch (FichierChiffreInvalide $e) {
            // Considère le fichier altéré si son contenu chiffré est illisible alors qu'il avait une empreinte.
            Log::error('Empreinte non scellée : fichier chiffré illisible', compact('type', 'id', 'chemin') + ['erreur' => $e->getMessage()]);

            if ($existante === null || $remplacement) {
                return null;
            }

            $existante->chemin = $chemin;

            return $this->appliquerResultat($existante, self::ILLISIBLE);
        }

        if ($empreinte === null) {
            Log::warning('Empreinte non scellée : fichier absent du stockage', compact('type', 'id', 'chemin'));

            return null;
        }

        if ($existante !== null && $remplacement) {
            $existante->forceFill([
                'chemin' => $chemin,
                'sha256' => $empreinte,
                'scelle_le' => now(),
                'verifie_le' => now(),
                'statut' => EmpreinteFichier::STATUT_OK,
            ])->save();

            return $existante;
        }

        if ($existante === null) {
            return EmpreinteFichier::create([
                'fichier_type' => $type,
                'fichier_id' => $id,
                'chemin' => $chemin,
                'sha256' => $empreinte,
                'scelle_le' => now(),
                'verifie_le' => now(),
                'statut' => EmpreinteFichier::STATUT_OK,
            ]);
        }

        $existante->chemin = $chemin;

        return $this->appliquerResultat($existante, $empreinte);
    }

    // Donne le chemin actuel du fichier d'après son enregistrement.
    public function cheminActuel(string $type, int $id): ?string
    {
        return match ($type) {
            EmpreinteFichier::TYPE_COURRIER => Courrier::withTrashed()->whereKey($id)->value('fichier_path'),
            EmpreinteFichier::TYPE_COURRIER_PDFA => Courrier::withTrashed()->whereKey($id)->value('fichier_pdfa_path'),
            EmpreinteFichier::TYPE_PIECE_JOINTE => PieceJointe::whereKey($id)->value('fichier_path'),
            default => null,
        };
    }

    // Vérifie le fichier à son emplacement actuel, pour ne pas signaler à tort un fichier déplacé.
    public function verifier(EmpreinteFichier $empreinte): EmpreinteFichier
    {
        $chemin = $this->cheminActuel($empreinte->fichier_type, $empreinte->fichier_id);

        if ($chemin !== null && $chemin !== $empreinte->chemin) {
            $empreinte->chemin = $chemin;
        }

        try {
            $calculee = $this->empreinteDe($empreinte->chemin);
        } catch (FichierChiffreInvalide) {
            // Signale un fichier modifié quand le contenu ne se déchiffre plus.
            $calculee = self::ILLISIBLE;
        }

        return $this->appliquerResultat($empreinte, $calculee);
    }

    private function appliquerResultat(EmpreinteFichier $empreinte, ?string $calculee): EmpreinteFichier
    {
        $statut = match (true) {
            $calculee === null => EmpreinteFichier::STATUT_MANQUANT,
            hash_equals($empreinte->sha256, $calculee) => EmpreinteFichier::STATUT_OK,
            default => EmpreinteFichier::STATUT_ALTEREE,
        };

        $alerteNouvelle = $statut !== EmpreinteFichier::STATUT_OK && $empreinte->statut !== $statut;
        $retabli = $statut === EmpreinteFichier::STATUT_OK
            && in_array($empreinte->statut, [EmpreinteFichier::STATUT_ALTEREE, EmpreinteFichier::STATUT_MANQUANT], true);

        $empreinte->statut = $statut;
        $empreinte->verifie_le = now();
        $empreinte->save();

        if ($alerteNouvelle) {
            $this->alerter($empreinte);
        }

        // Inscrit aussi la clôture d'une alerte dans l'historique.
        if ($retabli) {
            $this->tracer($empreinte, 'integrite_retablie', "Fichier conforme à son empreinte scellée : {$empreinte->chemin}");
        }

        return $empreinte;
    }

    // Lève une seule alerte par changement d'état, dans le journal d'erreurs et l'historique du courrier.
    private function alerter(EmpreinteFichier $empreinte): void
    {
        Log::critical('Intégrité d\'un fichier compromise', [
            'fichier_type' => $empreinte->fichier_type,
            'fichier_id' => $empreinte->fichier_id,
            'chemin' => $empreinte->chemin,
            'statut' => $empreinte->statut,
        ]);

        $this->tracer($empreinte, 'integrite_alerte', $empreinte->statut === EmpreinteFichier::STATUT_MANQUANT
            ? "Fichier introuvable sur le stockage : {$empreinte->chemin}"
            : "Le contenu du fichier ne correspond plus à son empreinte scellée : {$empreinte->chemin}");
    }

    private function tracer(EmpreinteFichier $empreinte, string $action, string $commentaire): void
    {
        $courrierId = $empreinte->fichier_type === EmpreinteFichier::TYPE_PIECE_JOINTE
            ? PieceJointe::whereKey($empreinte->fichier_id)->value('courrier_id')
            : $empreinte->fichier_id;

        if ($courrierId && Courrier::withTrashed()->whereKey($courrierId)->exists()) {
            CourrierHistorique::create([
                'courrier_id' => $courrierId,
                'auteur_id' => null,
                'action' => $action,
                'commentaire' => $commentaire,
            ]);
        }
    }
}
