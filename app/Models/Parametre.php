<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

// Paramètres du système, stockés dans une seule ligne en base, mise en cache et rechargée à chaque modification.
class Parametre extends Model
{
    public const CLE_CACHE = 'gec.parametres';

    protected $fillable = [
        'numero_reference_prefixe',
        'numero_reference_chiffres_sequence',
        'sla_jours_defaut',
        'sla_seuil_risque_jours',
        'sla_relance_jours',
        'sla_escalade_jours',
        'sla_par_type',
        'notifications_defaut',
        // Anciennes constantes codées en dur.
        'niveau_confidentialite_max',
        'scan_resolution_minimale',
        'ocr_confiance_minimale',
        'ocr_longueur_minimale_texte',
        'dashboard_delai_moyen_periode_jours',
        // Modèle de décharge.
        'decharge_modele',
        // Textes modifiables des autres documents PDF (bordereau, accusé de réception, rapports).
        'modeles_documents',
        // Format du numéro de décharge.
        'decharge_numero_prefixe',
        'decharge_numero_chiffres',
        // Durée de conservation par défaut des archives.
        'conservation_annees_defaut',
        // Validité d'un mot de passe en jours, 0 pour ne jamais l'expirer.
        'mot_de_passe_expiration_jours',
    ];

    // Repères remplacés à l'impression d'une décharge.
    public const REPERES_DECHARGE = [
        '{recu_par}' => 'personne de l\'entité qui signe la décharge à la réception de l\'original',
        '{titre_chef}' => 'son titre si c\'est le chef (Responsable, Chef de département, Directeur…), sinon « pour le compte de »',
        '{service}' => 'service destinataire',
        '{remis_par}' => 'agent qui remet l\'original',
        '{date_acceptation}' => 'date et heure de l\'acceptation dans GEC',
        '{reference}' => 'numéro de référence du courrier',
    ];

    protected function casts(): array
    {
        return [
            'numero_reference_chiffres_sequence' => 'integer',
            'conservation_annees_defaut' => 'integer',
            'mot_de_passe_expiration_jours' => 'integer',
            'sla_jours_defaut' => 'integer',
            'sla_seuil_risque_jours' => 'integer',
            'sla_relance_jours' => 'integer',
            'sla_escalade_jours' => 'integer',
            'sla_par_type' => 'array',
            'notifications_defaut' => 'array',
            'niveau_confidentialite_max' => 'integer',
            'scan_resolution_minimale' => 'integer',
            'ocr_confiance_minimale' => 'integer',
            'ocr_longueur_minimale_texte' => 'integer',
            'dashboard_delai_moyen_periode_jours' => 'integer',
            'decharge_modele' => 'array',
            'modeles_documents' => 'array',
            'decharge_numero_chiffres' => 'integer',
        ];
    }

    // Donne le numéro de décharge au format choisi, comme le numéro de référence.
    public function formaterNumeroDecharge(int $sequence, ?int $annee = null): string
    {
        $prefixe = $this->decharge_numero_prefixe ?: 'ACC';
        $chiffres = max(1, min(10, (int) ($this->decharge_numero_chiffres ?: 6)));

        return sprintf('%s-%d-%0'.$chiffres.'d', $prefixe, $annee ?? (int) now()->year, $sequence);
    }

    // Textes de la décharge, avec le texte par défaut pour un champ jamais enregistré.
    public static function modeleDechargeParDefaut(): array
    {
        return [
            'societe' => "NSIA Assurances - Service Courrier\nGestion Électronique du Courrier (GEC)",
            'ville' => (string) config('app.ville'),
            'titre' => 'DÉCHARGE',
            'sous_titre' => 'REMISE DE L\'ORIGINAL D\'UN COURRIER',
            'formule' => 'Je soussigné(e), {recu_par}, {titre_chef} {service}, reconnais avoir reçu de {remis_par} l\'original papier du courrier désigné ci-dessous, dont la réception par mon service a été acceptée dans GEC le {date_acceptation}.',
            'cadre_remis' => 'Remis par - Service Courrier',
            'cadre_recu' => 'Reçu par - {service}',
            'observations' => 'Observations / réserves éventuelles',
            'mention' => 'En foi de quoi, la présente décharge est délivrée pour servir et valoir ce que de droit.',
            'pied' => 'Toute remise est également tracée dans l\'historique du courrier.',
        ];
    }

    // Documents PDF dont les textes se modifient dans Paramètres › Modèles de documents (la décharge a sa propre section).
    // clé => [libellé, description, champs => [champ => [libellé, texte par défaut, longueur maximale]]].
    // Repères : {date} = date et heure de génération, {niveau} = niveau de confidentialité, {titre} = titre du rapport.
    public const MODELES_DOCUMENTS = [
        'bordereau' => [
            'libelle' => 'Bordereau d\'enregistrement',
            'description' => 'Fiche imprimée à l\'enregistrement d\'un courrier.',
            'champs' => [
                'titre' => ['Titre', 'GEC - Bordereau d\'enregistrement', 120],
                'pied' => ['Pied de page', 'Document généré le {date} - GEC Nsia Assurances.', 300],
            ],
        ],
        'accuse_reception' => [
            'libelle' => 'Accusé de réception (courrier confidentiel)',
            'description' => 'Preuve d\'enregistrement d\'un pli confidentiel, sans son contenu.',
            'champs' => [
                'titre' => ['Titre', 'GEC - Accusé de réception (courrier confidentiel)', 120],
                'mention' => ['Mention encadrée', 'Confidentiel - Niveau {niveau}', 120],
                'pied' => ['Pied de page', 'Document généré le {date} - GEC Nsia Assurances. Courrier non ouvert, non scanné : ce document est la seule preuve d\'enregistrement.', 400],
            ],
        ],
        'rapport' => [
            'libelle' => 'Rapports PDF',
            'description' => 'Bandeau et pied de page de tous les rapports (courriers, transferts, décharges…).',
            'champs' => [
                'marque' => ['Texte du bandeau', 'GEC · Gestion électronique du courrier', 120],
                'pied' => ['Pied de page', 'GEC · {titre} · {date}', 200],
            ],
        ],
    ];

    // Donne le texte d'un champ d'un document, avec le texte par défaut tant qu'il est vide, et ses repères remplacés.
    public static function texteDocument(string $document, string $champ, array $reperes = []): string
    {
        $defaut = (string) (self::MODELES_DOCUMENTS[$document]['champs'][$champ][1] ?? '');
        $saisi = self::actuel()->modeles_documents[$document][$champ] ?? null;
        $texte = is_string($saisi) && trim($saisi) !== '' ? $saisi : $defaut;

        return strtr($texte, ['{date}' => now()->format('d/m/Y à H:i')] + array_combine(
            array_map(fn ($k) => '{'.$k.'}', array_keys($reperes)),
            array_map('strval', array_values($reperes)),
        ));
    }

    // Règles de validation du modèle de décharge, partagées avec l'aperçu PDF.
    public static function reglesModeleDecharge(): array
    {
        return [
            'societe' => ['nullable', 'string', 'max:300'],
            'ville' => ['required', 'string', 'max:60'],
            'titre' => ['required', 'string', 'max:60'],
            'sous_titre' => ['nullable', 'string', 'max:120'],
            'formule' => ['required', 'string', 'max:1500'],
            'cadre_remis' => ['required', 'string', 'max:80'],
            'cadre_recu' => ['required', 'string', 'max:80'],
            'observations' => ['nullable', 'string', 'max:120'],
            'mention' => ['nullable', 'string', 'max:500'],
            'pied' => ['nullable', 'string', 'max:300'],
        ];
    }

    public function modeleDecharge(): array
    {
        $parDefaut = self::modeleDechargeParDefaut();
        $enregistre = array_intersect_key($this->decharge_modele ?? [], $parDefaut);

        return array_map(fn ($valeur) => (string) $valeur, array_merge($parDefaut, $enregistre));
    }

    // Met en cache seulement les attributs bruts, car un modèle complet revient corrompu du cache.
    public static function actuel(): self
    {
        $attributs = Cache::rememberForever(self::CLE_CACHE, fn () => self::query()->findOrFail(1)->getAttributes());

        $instance = new self;
        $instance->setRawAttributes($attributs, true);
        $instance->exists = true;

        return $instance;
    }

    // Invalide le cache après une modification depuis l'interface.
    public static function invaliderCache(): void
    {
        Cache::forget(self::CLE_CACHE);
    }

    // Donne le délai de traitement d'un type de document, ou le délai par défaut.
    public function delaiSlaPour(?string $typeDocument): int
    {
        if ($typeDocument !== null && array_key_exists($typeDocument, $this->sla_par_type ?? [])) {
            return (int) $this->sla_par_type[$typeDocument];
        }

        return $this->sla_jours_defaut;
    }
}
