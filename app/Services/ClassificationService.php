<?php

namespace App\Services;

use App\Models\Courrier;
use App\Models\RegleClassement;
use Illuminate\Support\Str;

class ClassificationService
{
    // Classe les courriers par règles simples, isolées ici pour pouvoir les remplacer plus tard par un modèle d'apprentissage.

    public const MAX_MOTS_CLES_OCR = 10;

    // Limite la longueur d'un mot-clé, un mot plus long étant presque toujours du bruit.
    public const LONGUEUR_MAX_MOT_CLE = 60;

    // Liste les mots vides français et anglais les plus fréquents.
    private const MOTS_VIDES = [
        'dans', 'pour', 'avec', 'sans', 'sous', 'vers', 'chez', 'cette', 'cela', 'ceci', 'celui', 'celle',
        'nous', 'vous', 'elle', 'elles', 'leur', 'leurs', 'votre', 'notre', 'mais', 'donc', 'ainsi', 'alors',
        'aussi', 'comme', 'plus', 'moins', 'tout', 'tous', 'toute', 'toutes', 'être', 'etre', 'avoir', 'fait',
        'faire', 'objet', 'monsieur', 'madame', 'bonjour', 'cordialement', 'merci', 'veuillez', 'agréer',
        'salutations', 'date', 'suite', 'part', 'entre', 'après', 'apres', 'avant', 'pendant', 'depuis',
        'aucun', 'aucune', 'autre', 'autres', 'même', 'meme', 'très', 'tres', 'bien', 'dont', 'ceux',
        'this', 'that', 'with', 'from', 'have', 'your', 'will', 'been', 'were', 'they', 'them', 'their',
        'which', 'what', 'when', 'where', 'about', 'there', 'would', 'could', 'should', 'dear', 'please',
    ];

    // Limite le nombre de courriers examinés pour la règle de l'expéditeur déjà routé.
    public const FENETRE_HISTORIQUE_EXPEDITEUR = 200;

    /**
     * @return array{type_document: ?string, service_id: ?int, regle_id: ?int, regle_nom: ?string, tags: string[], service_source: ?string}
     */
    public function classer(Courrier $courrier): array
    {
        $resultat = [
            'type_document' => null, 'service_id' => null, 'regle_id' => null,
            'regle_nom' => null, 'tags' => [], 'service_source' => null,
        ];

        $champs = [
            'objet' => self::normaliser($courrier->objet),
            'expediteur' => self::normaliser(trim($courrier->expediteur_nom.' '.$courrier->expediteur_organisation)),
            // Ignore un texte OCR de qualité insuffisante pour ne pas produire de fausse correspondance.
            'texte_ocr' => self::normaliser($courrier->texteOcrExploitable()),
        ];

        $regles = RegleClassement::query()
            ->where('actif', true)
            ->orderBy('priorite')
            ->orderBy('id')
            ->get();

        foreach ($regles as $regle) {
            if (! self::correspond($regle, $champs)) {
                continue;
            }

            $type = $regle->type_document_propose ?: null;
            $service = $regle->service_propose_id;

            // Retient la première règle, par priorité, qui propose un type ou un service.
            if ($resultat['regle_id'] === null && ($type !== null || $service !== null)) {
                $resultat['regle_id'] = $regle->id;
                $resultat['regle_nom'] = $regle->nom;
            }

            $resultat['type_document'] ??= $type;

            if ($resultat['service_id'] === null && $service !== null) {
                $resultat['service_id'] = $service;
                $resultat['service_source'] = 'regle';
            }

            // Cumule les étiquettes de toutes les règles qui correspondent.
            foreach ($regle->tags ?? [] as $tag) {
                $resultat['tags'][] = self::libelle($tag);
            }
        }

        $resultat['tags'] = array_values(array_unique(array_filter($resultat['tags'])));

        // Propose le service déjà utilisé pour cet expéditeur, prioritaire sur les règles de mots-clés.
        if ($service = self::proposerServiceParHistoriqueExpediteur($courrier)) {
            $resultat['service_id'] = $service;
            $resultat['service_source'] = 'historique';

            // Retient l'historique comme seule origine de la proposition quand aucune règle n'a proposé de type.
            if ($resultat['regle_id'] === null) {
                $resultat['regle_nom'] = "Historique de l'expéditeur";
            }
        }

        return $resultat;
    }

    // Cherche le dernier courrier du même expéditeur dont le classement a été validé par un agent.
    private static function proposerServiceParHistoriqueExpediteur(Courrier $courrier): ?int
    {
        $nom = self::normaliser($courrier->expediteur_nom);
        $organisation = self::normaliser($courrier->expediteur_organisation);

        if ($nom === '' && $organisation === '') {
            return null;
        }

        $historique = Courrier::query()
            ->where('classement_statut', 'valide')
            ->whereKeyNot($courrier->id)
            ->whereNotNull('service_id')
            ->where(fn ($q) => $q->whereNotNull('expediteur_nom')->orWhereNotNull('expediteur_organisation'))
            ->orderByDesc('updated_at')
            ->limit(self::FENETRE_HISTORIQUE_EXPEDITEUR)
            ->get(['id', 'expediteur_nom', 'expediteur_organisation', 'service_id']);

        foreach ($historique as $candidat) {
            $memeNom = $nom !== '' && self::normaliser($candidat->expediteur_nom) === $nom;
            $memeOrganisation = $organisation !== '' && self::normaliser($candidat->expediteur_organisation) === $organisation;

            if ($memeNom || $memeOrganisation) {
                return $candidat->service_id;
            }
        }

        return null;
    }

    /**
     * Extrait du texte OCR les mots significatifs les plus fréquents, hors mots vides et nombres.
     *
     * @return string[]
     */
    public function extraireMotsCles(?string $texte, int $max = self::MAX_MOTS_CLES_OCR): array
    {
        if (blank($texte)) {
            return [];
        }

        $frequences = [];

        // Sépare les mots aux apostrophes.
        foreach (preg_split('/[^\p{L}\p{N}-]+/u', mb_strtolower($texte)) as $mot) {
            $mot = trim($mot, '-');
            $longueur = mb_strlen($mot);

            // Ne garde que les lettres et les traits d'union, pour écarter nombres, dates et bruit OCR.
            if ($longueur < 4 || $longueur > self::LONGUEUR_MAX_MOT_CLE || ! preg_match('/^\p{L}[\p{L}-]*\p{L}$/u', $mot) || in_array($mot, self::MOTS_VIDES, true)) {
                continue;
            }

            $frequences[$mot] = ($frequences[$mot] ?? 0) + 1;
        }

        uksort($frequences, fn ($a, $b) => [$frequences[$b], $a] <=> [$frequences[$a], $b]);

        return array_slice(array_keys($frequences), 0, $max);
    }

    /** @param array<string, string> $champs */
    private static function correspond(RegleClassement $regle, array $champs): bool
    {
        $surveilles = $regle->champs ?: RegleClassement::CHAMPS;
        $meule = implode(' ', array_intersect_key($champs, array_flip($surveilles)));

        if (trim($meule) === '') {
            return false;
        }

        foreach ($regle->mots_cles ?? [] as $motCle) {
            $motCle = self::normaliser($motCle);

            if ($motCle !== '' && str_contains($meule, $motCle)) {
                return true;
            }
        }

        return false;
    }

    // Compare sans tenir compte de la casse ni des accents.
    public static function normaliser(?string $texte): string
    {
        return trim(preg_replace('/\s+/', ' ', Str::ascii(mb_strtolower((string) $texte))));
    }

    public static function libelle(string $tag): string
    {
        return mb_strtolower(trim($tag));
    }
}
