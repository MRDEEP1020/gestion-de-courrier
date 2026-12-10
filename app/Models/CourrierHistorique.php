<?php

namespace App\Models;

use App\Concerns\EcritureSeule;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CourrierHistorique extends Model
{
    // Ne se modifie ni ne se supprime jamais, sans date de mise à jour.
    use EcritureSeule;

    const UPDATED_AT = null;

    protected $fillable = ['courrier_id', 'auteur_id', 'action', 'commentaire'];

    public function courrier(): BelongsTo
    {
        return $this->belongsTo(Courrier::class);
    }

    public function auteur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'auteur_id');
    }

    // Donne le libellé, l'icône et la couleur de chaque action de l'historique, avec un repli neutre pour une action inconnue.
    private const AFFICHAGE = [
        'creation' => ['libelle' => 'Courrier enregistré', 'icone' => 'document-plus', 'couleur' => 'blue'],
        'modification' => ['libelle' => 'Informations modifiées', 'icone' => 'pencil-square', 'couleur' => 'neutre'],
        'numerisation' => ['libelle' => 'Document numérisé', 'icone' => 'camera', 'couleur' => 'blue'],
        'transfert' => ['libelle' => 'Transféré au service', 'icone' => 'paper-airplane', 'couleur' => 'blue'],
        // Acceptation, refus et remise de l'original au service destinataire.
        'transfert_accepte' => ['libelle' => 'Accepté par le service', 'icone' => 'check-circle', 'couleur' => 'success'],
        'transfert_refuse' => ['libelle' => 'Refusé par le service', 'icone' => 'x-circle', 'couleur' => 'warning'],
        'original_remis' => ['libelle' => 'Original papier remis', 'icone' => 'document-check', 'couleur' => 'success'],
        'reception_original_signee' => ['libelle' => 'Réception de l\'original signée', 'icone' => 'pencil-square', 'couleur' => 'success'],
        // Transmission par le responsable d'une entité à l'une de ses unités.
        'transmission' => ['libelle' => 'Transmis à une unité', 'icone' => 'arrow-down-right', 'couleur' => 'blue'],
        'service_valide_dga' => ['libelle' => 'Service validé par la DG', 'icone' => 'check-circle', 'couleur' => 'blue'],
        'confidentialite_modifiee_dga' => ['libelle' => 'Confidentialité modifiée', 'icone' => 'lock-closed', 'couleur' => 'navy'],
        'confidentiel_remis' => ['libelle' => 'Pli confidentiel remis', 'icone' => 'lock-open', 'couleur' => 'navy'],
        'affectation' => ['libelle' => 'Affecté', 'icone' => 'user-plus', 'couleur' => 'blue'],
        'reaffectation' => ['libelle' => 'Réaffecté', 'icone' => 'arrow-path', 'couleur' => 'blue'],
        'traitement_demarre' => ['libelle' => 'Traitement démarré', 'icone' => 'play', 'couleur' => 'blue'],
        'soumis_validation' => ['libelle' => 'Soumis pour validation', 'icone' => 'paper-airplane', 'couleur' => 'blue'],
        'validation_acceptee' => ['libelle' => 'Validé', 'icone' => 'check-badge', 'couleur' => 'success'],
        'validation_refusee' => ['libelle' => 'Renvoyé pour correction', 'icone' => 'arrow-uturn-left', 'couleur' => 'warning'],
        'mise_en_attente' => ['libelle' => 'Mis en attente d\'information', 'icone' => 'pause', 'couleur' => 'warning'],
        'reprise' => ['libelle' => 'Traitement repris', 'icone' => 'play-circle', 'couleur' => 'blue'],
        'rejet' => ['libelle' => 'Rejeté', 'icone' => 'x-circle', 'couleur' => 'danger'],
        'archivage_automatique' => ['libelle' => 'Archivé automatiquement', 'icone' => 'archive-box', 'couleur' => 'neutre'],
        'decharge_emise' => ['libelle' => 'Décharge émise (original emprunté)', 'icone' => 'arrow-up-tray', 'couleur' => 'neutre'],
        'decharge_rendue' => ['libelle' => 'Original rendu', 'icone' => 'arrow-down-tray', 'couleur' => 'success'],
        'classement_propose' => ['libelle' => 'Classement proposé automatiquement', 'icone' => 'sparkles', 'couleur' => 'blue'],
        'classement_valide' => ['libelle' => 'Classement validé', 'icone' => 'check', 'couleur' => 'success'],
        'classement_ignore' => ['libelle' => 'Classement ignoré', 'icone' => 'x-mark', 'couleur' => 'neutre'],
        'classement_retire' => ['libelle' => 'Retiré du classement automatique', 'icone' => 'folder-minus', 'couleur' => 'neutre'],
        'classement_dossier' => ['libelle' => 'Classé dans un dossier', 'icone' => 'folder', 'couleur' => 'blue'],
        'declassement_dossier' => ['libelle' => 'Retiré d\'un dossier', 'icone' => 'folder-minus', 'couleur' => 'neutre'],
        'courrier_ajoute' => ['libelle' => 'Ajouté à un dossier', 'icone' => 'folder-plus', 'couleur' => 'blue'],
        'courrier_retire' => ['libelle' => 'Retiré d\'un dossier', 'icone' => 'folder-minus', 'couleur' => 'neutre'],
        'ajout_piece_jointe' => ['libelle' => 'Pièce jointe ajoutée', 'icone' => 'paper-clip', 'couleur' => 'blue'],
        'mot_cle_ajoute' => ['libelle' => 'Mot-clé ajouté', 'icone' => 'tag', 'couleur' => 'blue'],
        'mot_cle_retire' => ['libelle' => 'Mot-clé retiré', 'icone' => 'tag', 'couleur' => 'neutre'],
        'suppression' => ['libelle' => 'Supprimé', 'icone' => 'trash', 'couleur' => 'danger'],
        'ocr_echec' => ['libelle' => 'Échec de l\'extraction du texte', 'icone' => 'exclamation-triangle', 'couleur' => 'danger'],
        'alerte_escalade' => ['libelle' => 'Alerte de retard envoyée', 'icone' => 'bell-alert', 'couleur' => 'danger'],
        // Relances manuelles et alertes automatiques.
        'relance' => ['libelle' => 'Relance envoyée', 'icone' => 'bell-alert', 'couleur' => 'warning'],
        // Conformité de l'archivage.
        'conservation_prolongee' => ['libelle' => 'Conservation prolongée', 'icone' => 'clock', 'couleur' => 'neutre'],
        'gel_juridique' => ['libelle' => 'Placé sous gel juridique', 'icone' => 'lock-closed', 'couleur' => 'warning'],
        'gel_juridique_leve' => ['libelle' => 'Gel juridique levé', 'icone' => 'lock-open', 'couleur' => 'neutre'],
        'destruction' => ['libelle' => 'Archive détruite (échéance de conservation)', 'icone' => 'trash', 'couleur' => 'danger'],
        'integrite_alerte' => ['libelle' => 'Alerte d\'intégrité du fichier', 'icone' => 'shield-exclamation', 'couleur' => 'danger'],
        'integrite_retablie' => ['libelle' => 'Intégrité du fichier confirmée', 'icone' => 'shield-check', 'couleur' => 'success'],
        'alerte_risque' => ['libelle' => 'Alerte automatique - bientôt en retard', 'icone' => 'bell', 'couleur' => 'warning'],
        'alerte_retard' => ['libelle' => 'Relance automatique - en retard', 'icone' => 'bell-alert', 'couleur' => 'danger'],
        // Circuits Signature DG et Trésorerie.
        'envoye_signature_dg' => ['libelle' => 'Envoyé en signature DG', 'icone' => 'paper-airplane', 'couleur' => 'navy'],
        'signe_dg_cloture' => ['libelle' => 'Signé par la DG - clôturé', 'icone' => 'identification', 'couleur' => 'success'],
        'signe_dg_tresorerie' => ['libelle' => 'Signé par la DG - transmis à la trésorerie', 'icone' => 'identification', 'couleur' => 'navy'],
        'traite_tresorerie' => ['libelle' => 'Traité par la trésorerie', 'icone' => 'banknotes', 'couleur' => 'success'],
    ];

    public function libelle(): string
    {
        return isset(self::AFFICHAGE[$this->action])
            ? __(self::AFFICHAGE[$this->action]['libelle'])
            : str_replace('_', ' ', $this->action);
    }

    public function icone(): string
    {
        return self::iconePourAction($this->action);
    }

    // Donne les classes de l'icône dans son badge, pour ne pas répéter le choix de couleur dans la vue.
    public function classesIcone(): string
    {
        return self::classesIconePourCouleur(self::couleurPourAction($this->action));
    }

    // Expose les mêmes icône et couleur pour les notifications, depuis une seule source.
    public static function iconePourAction(string $action): string
    {
        return self::AFFICHAGE[$action]['icone'] ?? 'clock';
    }

    public static function couleurPourAction(string $action): string
    {
        return self::AFFICHAGE[$action]['couleur'] ?? 'neutre';
    }

    public static function classesIconePourCouleur(string $couleur): string
    {
        return match ($couleur) {
            'blue' => 'bg-brand-blue-pale text-brand-blue',
            'success' => 'bg-brand-success-light text-brand-success-dark',
            'warning' => 'bg-brand-warning-light text-brand-warning-dark',
            'danger' => 'bg-brand-danger-light text-brand-danger-dark',
            'navy' => 'bg-brand-navy/10 text-brand-navy',
            default => 'bg-brand-disabled-bg text-brand-text-secondary',
        };
    }
}
