<?php

namespace App\Policies;

use App\Models\Courrier;
use App\Models\TransfertService;
use App\Models\User;
use App\Services\ConservationService;
use App\Services\WorkflowService;

class CourrierPolicy
{
    // Centralise les droits d'accès aux courriers, vérifiés par les privilèges de l'utilisateur plutôt que dans les vues.

    // Réserve la saisie à l'agent courrier ou au secrétariat, l'administrateur gardant tout accès.
    public function create(User $user): bool
    {
        return $user->hasPrivilege('courriers.creer');
    }

    // Compare le niveau de confidentialité de l'utilisateur à celui du courrier, en plus des privilèges, pour toute action sur un courrier précis.
    private function niveauSuffisant(User $user, Courrier $courrier): bool
    {
        return $user->niveauConfidentialiteEffectif() >= $courrier->confidentialite;
    }

    // Applique l'accès par dossier, seuls les courriers rangés dans un dossier héritant de sa restriction.
    private function accesDossierSuffisant(User $user, Courrier $courrier): bool
    {
        if ($courrier->dossier_classement_id === null) {
            return true;
        }

        $dossier = $courrier->dossierClassement;

        if ($dossier === null) {
            // Ne bloque jamais l'accès quand le dossier a disparu.
            return true;
        }

        if ($user->hasPrivilege('dossiers_classement.gerer_tout')) {
            return true;
        }

        // Ne cache pas un courrier à ceux qui travaillent dessus.
        if ($courrier->impliqueUtilisateur($user)) {
            return true;
        }

        if ($user->id === $dossier->cree_par_id || $user->id === $dossier->responsable_id) {
            return true;
        }

        return $dossier->utilisateursAutorises()->where('users.id', $user->id)->exists();
    }

    // Restreint un utilisateur qui a un périmètre aux courriers de son service, sans rien changer pour les autres.
    private function accesPerimetreSuffisant(User $user, Courrier $courrier): bool
    {
        return $courrier->estDansLePerimetreDe($user);
    }

    // Vérifie un privilège, en prêtant au représentant d'un chef absent ceux de ce chef pour le service du courrier.
    private function privilege(User $user, Courrier $courrier, string $cle): bool
    {
        return $user->hasPrivilege($cle)
            || ($courrier->service?->privilegeDuChefPour($user, $cle) ?? false);
    }

    // Indique qu'il dirige le service du courrier (chef ou représentant en cours) et qu'il a ce privilège de chef.
    private function agitCommeChef(User $user, Courrier $courrier, string $cle): bool
    {
        return ($courrier->service?->estDirigePar($user) ?? false)
            && $this->privilege($user, $courrier, $cle);
    }

    // Indique qu'il a signé la décharge du dernier transfert de ce courrier.
    private function aSigneLaDecharge(User $user, Courrier $courrier): bool
    {
        return $courrier->dernierTransfert?->reception_signee_par_id === $user->id;
    }

    // Vérifie d'abord le périmètre du profil, pour bloquer aussi un accès par lien direct.
    public function view(User $user, Courrier $courrier): bool
    {
        if (! $this->niveauSuffisant($user, $courrier)) {
            return false;
        }

        if (! $this->accesDossierSuffisant($user, $courrier)) {
            return false;
        }

        if (! $this->accesPerimetreSuffisant($user, $courrier)) {
            return false;
        }

        if ($user->hasPrivilege('courriers.voir_tout')) {
            return true;
        }

        // Laisse le responsable du service, ou son représentant, voir l'enveloppe d'un courrier transféré, mais pas son contenu avant l'acceptation.
        if ($this->agitCommeChef($user, $courrier, 'courriers.voir_service')) {
            return true;
        }

        // Donne au représentant d'un chef absent la même consultation que ce chef sur les unités placées sous son entité.
        if ($courrier->service_id !== null && in_array($courrier->service_id, $user->idsServicesSupervisesEnRepresentation(), true)) {
            return true;
        }

        // Laisse la personne qui a signé la décharge suivre le courrier, en lecture seule.
        if ($this->aSigneLaDecharge($user, $courrier)) {
            return true;
        }

        // Laisse au service de suivi la lecture du courrier, sans action sur le circuit.
        if (($user->hasPrivilege('courriers.voir_service') || $user->hasPrivilege('courriers.voir_affecte')) && in_array($user->id, $courrier->idsResponsablesSuivi(), true)) {
            return true;
        }

        // Étend la consultation aux services des unités que dirige l'utilisateur, en lecture seule.
        if ($user->hasPrivilege('courriers.voir_service')
            && $courrier->service_id !== null
            && in_array($courrier->service_id, $user->idsServicesSupervises(), true)) {
            return true;
        }

        if ($user->hasPrivilege('courriers.voir_propre') && $courrier->estCreeParUtilisateur($user)) {
            return true;
        }

        if ($user->hasPrivilege('courriers.voir_affecte') && $courrier->affectationCourante?->user_id === $user->id) {
            return true;
        }

        // Retire les anciennes branches du routage DGA.

        // Garde la consultation, en lecture seule, des courriers que la DGA a validés avant la fin de l'ancien routage.
        if ($user->hasPrivilege('courriers.voir_transferes') && $courrier->estTransferePar($user)) {
            return true;
        }

        // Donne l'accès à un pli confidentiel envoyé directement à cet utilisateur, même une fois remis.
        if ($user->hasPrivilege('courriers.voir_confidentiel_recu')
            && $courrier->confidentiel_direct
            && $courrier->destinataire_transfert_id === $user->id) {
            return true;
        }

        return false;
    }

    // Permet au destinataire d'un pli confidentiel de le marquer remis, avant son archivage automatique.
    public function cloturerConfidentiel(User $user, Courrier $courrier): bool
    {
        if (! $this->niveauSuffisant($user, $courrier)) {
            return false;
        }

        return $user->hasPrivilege('courriers.cloturer_confidentiel')
            && $courrier->confidentiel_direct
            && $courrier->statut === 'enregistre'
            && $courrier->destinataire_transfert_id === $user->id;
    }

    // Permet de corriger un enregistrement dans le même périmètre que la consultation.
    public function update(User $user, Courrier $courrier): bool
    {
        if (! $this->niveauSuffisant($user, $courrier)) {
            return false;
        }

        if (! $this->accesDossierSuffisant($user, $courrier)) {
            return false;
        }

        if (! $this->accesPerimetreSuffisant($user, $courrier)) {
            return false;
        }

        // Interdit de modifier un courrier archivé, qui reste consultable.
        if ($courrier->statut === 'archive') {
            return false;
        }

        // Limite les privilèges « tout » aux courriers que l'utilisateur peut consulter.
        if ($user->hasPrivilege('courriers.modifier_tout')) {
            return $this->view($user, $courrier);
        }

        if ($user->hasPrivilege('courriers.modifier_propre') && $courrier->estCreeParUtilisateur($user)) {
            return true;
        }

        return false;
    }

    public function archive(User $user, $courrier): bool
    {
        // Prépare l'archivage manuel, sans effet tant que l'action n'existe pas.
        return $user->hasPrivilege('courriers.archiver');
    }

    // Permet d'emprunter l'original d'un courrier archivé, à condition de pouvoir le consulter et d'avoir le privilège.
    public function emettreDecharge(User $user, Courrier $courrier): bool
    {
        if ($courrier->statut !== 'archive') {
            return false;
        }

        if (! $this->niveauSuffisant($user, $courrier) || ! $this->accesDossierSuffisant($user, $courrier) || ! $this->accesPerimetreSuffisant($user, $courrier)) {
            return false;
        }

        return $user->hasPrivilege('courriers.emettre_decharge');
    }

    // Permet d'affecter ou de réaffecter au responsable du service concerné ou à un administrateur.
    public function affecter(User $user, Courrier $courrier): bool
    {
        if (! $this->niveauSuffisant($user, $courrier)) {
            return false;
        }

        if (! $this->accesDossierSuffisant($user, $courrier)) {
            return false;
        }

        if (! $this->accesPerimetreSuffisant($user, $courrier)) {
            return false;
        }

        if ($courrier->statut === 'archive') {
            return false;
        }

        if ($user->hasPrivilege('courriers.affecter_tout')) {
            return $this->view($user, $courrier);
        }

        if ($this->agitCommeChef($user, $courrier, 'courriers.affecter_service')) {
            return true;
        }

        return false;
    }

    // Permet au responsable d'une entité de transmettre un courrier accepté à l'une de ses unités, une fois la décharge faite.
    public function transmettre(User $user, Courrier $courrier): bool
    {
        return $courrier->statut === 'enregistre'
            && $courrier->service_id !== null
            && ! $courrier->confidentiel_direct
            && $courrier->dechargeTerminee()
            && $this->privilege($user, $courrier, 'courriers.transmettre')
            && $this->affecter($user, $courrier);
    }

    // Autorise la première affectation seulement à l'étape « Accepté — à affecter », une fois la décharge remise et signée.
    public function affecterPremiere(User $user, Courrier $courrier): bool
    {
        return $courrier->statut === 'enregistre'
            && $courrier->dechargeTerminee()
            && $this->affecter($user, $courrier);
    }

    // Autorise le raccourci « Traiter moi-même » seulement depuis le statut d'enregistrement, comme la première affectation.
    public function traiterMoiMeme(User $user, Courrier $courrier): bool
    {
        return $this->affecterPremiere($user, $courrier)
            && $this->privilege($user, $courrier, 'courriers.traiter_affecte');
    }

    // Permet de fixer le délai de traitement tant que le courrier est en circuit et accepté par son service.
    public function fixerDelai(User $user, Courrier $courrier): bool
    {
        return $this->privilege($user, $courrier, 'courriers.fixer_delai')
            && in_array($courrier->statut, WorkflowService::statutsActifs(), true)
            && ! in_array($courrier->statut, ['en_attente_de_transfert', 'en_cours_de_transfert'], true)
            && $this->affecter($user, $courrier);
    }

    // Réserve le démarrage et la soumission au collaborateur affecté ou à un administrateur.
    public function traiter(User $user, Courrier $courrier): bool
    {
        if (! $this->niveauSuffisant($user, $courrier)) {
            return false;
        }

        if (! $this->accesDossierSuffisant($user, $courrier)) {
            return false;
        }

        if (! $this->accesPerimetreSuffisant($user, $courrier)) {
            return false;
        }

        if ($courrier->statut === 'archive') {
            return false;
        }

        // Interdit tout traitement tant que l'original n'est pas marqué remis.
        if (! $courrier->originalRemis()) {
            return false;
        }

        if ($user->hasPrivilege('courriers.traiter_tout')) {
            return $this->view($user, $courrier);
        }

        if ($user->hasPrivilege('courriers.traiter_affecte') && $courrier->affectationCourante?->user_id === $user->id) {
            return true;
        }

        return false;
    }

    // Réserve la validation au responsable du service concerné.
    public function valider(User $user, Courrier $courrier): bool
    {
        if (! $this->niveauSuffisant($user, $courrier)) {
            return false;
        }

        if (! $this->accesDossierSuffisant($user, $courrier)) {
            return false;
        }

        if (! $this->accesPerimetreSuffisant($user, $courrier)) {
            return false;
        }

        if ($courrier->statut === 'archive') {
            return false;
        }

        if ($user->hasPrivilege('courriers.valider_tout')) {
            return $this->view($user, $courrier);
        }

        if ($this->agitCommeChef($user, $courrier, 'courriers.valider_service')) {
            return true;
        }

        return false;
    }

    // Permet à l'accueil de transférer un courrier entrant au service concerné, à un administrateur ou à celui qui l'a créé.
    public function transferer(User $user, Courrier $courrier): bool
    {
        if (! $this->niveauSuffisant($user, $courrier)) {
            return false;
        }

        if (! $this->accesDossierSuffisant($user, $courrier)) {
            return false;
        }

        if (! $this->accesPerimetreSuffisant($user, $courrier)) {
            return false;
        }

        if ($courrier->statut === 'archive') {
            return false;
        }

        if ($user->hasPrivilege('courriers.transferer_tout')) {
            return $this->view($user, $courrier);
        }

        return $user->hasPrivilege('courriers.transferer_propre') && $courrier->estCreeParUtilisateur($user);
    }

    // Permet à un responsable qui en a le privilège d'envoyer en signature DG au lieu de valider.
    public function envoyerSignatureDg(User $user, Courrier $courrier): bool
    {
        return $user->hasPrivilege('courriers.envoyer_signature_dg') && $this->valider($user, $courrier);
    }

    // Permet à la DG de signer, puis de clôturer ou de transmettre à la trésorerie.
    public function signerDg(User $user, Courrier $courrier): bool
    {
        if (! $this->niveauSuffisant($user, $courrier)) {
            return false;
        }

        if (! $this->accesDossierSuffisant($user, $courrier)) {
            return false;
        }

        if (! $this->accesPerimetreSuffisant($user, $courrier)) {
            return false;
        }

        if ($courrier->statut !== 'en_attente_signature_dg') {
            return false;
        }

        return $user->hasPrivilege('courriers.dga_signer');
    }

    public function traiterTresorerie(User $user, Courrier $courrier): bool
    {
        if (! $this->niveauSuffisant($user, $courrier)) {
            return false;
        }

        if (! $this->accesDossierSuffisant($user, $courrier)) {
            return false;
        }

        if (! $this->accesPerimetreSuffisant($user, $courrier)) {
            return false;
        }

        if ($courrier->statut !== 'en_attente_tresorerie') {
            return false;
        }

        return $user->hasPrivilege('courriers.traiter_tresorerie');
    }

    // Permet de ranger un courrier dans un dossier dès qu'on peut le voir, le verrou réel étant côté dossier.
    public function classer(User $user, Courrier $courrier): bool
    {
        // Exige le privilège d'action en plus de la consultation.
        return $user->hasPrivilege('courriers.classer') && $this->view($user, $courrier);
    }

    // ===== Un privilège par action ou lecture =====

    // Permet au chef qui traite lui-même un courrier de le valider directement, sans le soumettre ni le rejeter.
    private function traiteLuiMeme(User $user, Courrier $courrier): bool
    {
        return $courrier->affectationCourante?->user_id === $user->id
            && $this->valider($user, $courrier);
    }

    public function reaffecter(User $user, Courrier $courrier): bool
    {
        return $this->privilege($user, $courrier, 'courriers.reaffecter')
            && $this->affecter($user, $courrier)
            && ! $this->traiteLuiMeme($user, $courrier);
    }

    public function soumettreValidation(User $user, Courrier $courrier): bool
    {
        return $user->hasPrivilege('courriers.soumettre_validation')
            && $this->traiter($user, $courrier)
            && ! $this->traiteLuiMeme($user, $courrier);
    }

    // Permet de soumettre et valider d'un coup quand la même personne traite et valide.
    public function validerDirectement(User $user, Courrier $courrier): bool
    {
        return $courrier->statut === 'en_traitement'
            && $user->hasPrivilege('courriers.soumettre_validation')
            && $this->traiter($user, $courrier)
            && $this->valider($user, $courrier);
    }

    public function renvoyerCorrection(User $user, Courrier $courrier): bool
    {
        return $this->privilege($user, $courrier, 'courriers.renvoyer_correction') && $this->valider($user, $courrier);
    }

    // Refuse plutôt que de rejeter un courrier en attente d'acceptation.
    public function rejeter(User $user, Courrier $courrier): bool
    {
        return $this->privilege($user, $courrier, 'courriers.rejeter')
            && $courrier->statut !== 'en_cours_de_transfert'
            && $this->valider($user, $courrier)
            && ! $this->traiteLuiMeme($user, $courrier);
    }

    // Ouvre la mise en attente au collaborateur affecté comme au responsable.
    public function mettreEnAttente(User $user, Courrier $courrier): bool
    {
        return $this->privilege($user, $courrier, 'courriers.mettre_en_attente')
            && ($this->traiter($user, $courrier) || $this->valider($user, $courrier));
    }

    public function reprendre(User $user, Courrier $courrier): bool
    {
        return $this->privilege($user, $courrier, 'courriers.reprendre')
            && ($this->traiter($user, $courrier) || $this->valider($user, $courrier));
    }

    // Permet à la personne affectée d'un service de suivi d'orienter le courrier vers le service concerné.
    public function orienter(User $user, Courrier $courrier): bool
    {
        return in_array($courrier->statut, ['affecte', 'en_traitement'], true)
            && (bool) $courrier->service?->suivi_transmissions
            && $courrier->affectationCourante?->user_id === $user->id
            && $this->view($user, $courrier);
    }

    // Permet de relancer la personne affectée sur un courrier affecté à quelqu'un d'autre.
    public function relancer(User $user, Courrier $courrier): bool
    {
        $affecteId = $courrier->affectationCourante?->user_id;

        // Laisse le service de suivi relancer sans privilège dédié.
        $suivi = $courrier->suivis()->with('service:id,responsable_id')->get()
            ->contains(fn ($s) => $s->user_id === $user->id || ($s->service?->estDirigePar($user) ?? false));

        if ($suivi && in_array($courrier->statut, WorkflowService::STATUTS_RELANCE_SUIVI, true)) {
            $cible = app(WorkflowService::class)->destinataireRelance($courrier);

            return $cible !== null && $cible->id !== $user->id && $this->view($user, $courrier);
        }

        return $this->privilege($user, $courrier, 'courriers.relancer')
            && in_array($courrier->statut, WorkflowService::STATUTS_RELANCE, true)
            && $affecteId !== null
            && $affecteId !== $user->id
            && $this->view($user, $courrier);
    }

    public function validerClassement(User $user, Courrier $courrier): bool
    {
        return $user->hasPrivilege('courriers.valider_classement') && $this->update($user, $courrier);
    }

    public function gererMotsCles(User $user, Courrier $courrier): bool
    {
        return $user->hasPrivilege('courriers.gerer_mots_cles') && $this->update($user, $courrier);
    }

    public function voirHistorique(User $user, Courrier $courrier): bool
    {
        return $user->hasPrivilege('courriers.voir_historique') && $this->view($user, $courrier);
    }

    public function voirTexteOcr(User $user, Courrier $courrier): bool
    {
        return $user->hasPrivilege('courriers.voir_texte_ocr') && $this->voirContenu($user, $courrier);
    }

    public function voirPiecesJointes(User $user, Courrier $courrier): bool
    {
        return $user->hasPrivilege('courriers.voir_pieces_jointes') && $this->voirContenu($user, $courrier);
    }

    // Contrôle la visibilité du bloc de numérisation, d'OCR et de classement de la fiche.
    public function voirTraitementDocument(User $user, Courrier $courrier): bool
    {
        return $user->hasPrivilege('courriers.voir_traitement_document') && $this->voirContenu($user, $courrier);
    }

    // Prévoit les privilèges des boutons « Répondre » et « Créer une note », pas encore fonctionnels.
    public function repondre(User $user, Courrier $courrier): bool
    {
        return $user->hasPrivilege('courriers.repondre') && $this->view($user, $courrier);
    }

    public function creerNote(User $user, Courrier $courrier): bool
    {
        return $user->hasPrivilege('courriers.creer_note') && $this->view($user, $courrier);
    }

    public function voirEnregistres(User $user): bool
    {
        return $user->hasPrivilege('courriers.voir_enregistres');
    }

    public function voirMesCourriers(User $user): bool
    {
        return $user->hasPrivilege('courriers.voir_mes_courriers');
    }

    // Donne accès à la page des statistiques, bornées au périmètre de l'utilisateur.
    public function voirStatistiques(User $user): bool
    {
        return $user->hasPrivilege('statistiques.consulter');
    }

    // ===== Conformité de l'archivage =====

    // Donne accès à la page Sécurité et audit.
    public function voirSecuriteAudit(User $user): bool
    {
        return $user->hasPrivilege('administration.audit');
    }

    // Donne accès au journal des consultations, limité aux courriers consultables.
    public function voirConsultations(User $user, ?Courrier $courrier = null): bool
    {
        return $user->hasPrivilege('courriers.voir_consultations')
            && ($courrier === null || $this->view($user, $courrier));
    }

    // Gère les durées de conservation, les prolongations et le gel juridique.
    public function gererConservation(User $user): bool
    {
        return $user->hasPrivilege('archives.gerer_conservation');
    }

    // Permet de détruire une archive échue, jamais sous gel juridique.
    public function detruire(User $user, Courrier $courrier): bool
    {
        return $this->gererConservation($user)
            && app(ConservationService::class)->peutEtreDetruit($courrier);
    }

    // Réserve l'acceptation et le refus au chef de l'entité destinataire (responsable, chef de département, directeur)
    // qui en a le privilège, ou au représentant désigné pendant son absence.
    public function accepterTransfert(User $user, Courrier $courrier): bool
    {
        if ($courrier->statut !== 'en_cours_de_transfert') {
            return false;
        }

        if (! $this->niveauSuffisant($user, $courrier) || ! $this->accesDossierSuffisant($user, $courrier) || ! $this->accesPerimetreSuffisant($user, $courrier)) {
            return false;
        }

        return $this->agitCommeChef($user, $courrier, 'courriers.accepter_transfert');
    }

    // Accepter (seul, ou avec la signature dans le même geste) : n'importe qui de l'entité destinataire, ou d'une entité qui en dépend,
    // pas seulement le chef. Refuser reste réservé au chef.
    public function accepterDansLEntite(User $user, Courrier $courrier): bool
    {
        if ($courrier->statut !== 'en_cours_de_transfert' || ! $user->hasPrivilege('courriers.signer_decharge')) {
            return false;
        }

        if (! $this->niveauSuffisant($user, $courrier) || ! $this->accesDossierSuffisant($user, $courrier) || ! $this->accesPerimetreSuffisant($user, $courrier)) {
            return false;
        }

        $transfert = $courrier->dernierTransfert;

        if ($transfert === null || $transfert->statut !== TransfertService::EN_ATTENTE || $transfert->service_id === null || $transfert->transfere_par_id === $user->id) {
            return false;
        }

        return in_array((int) $transfert->service_id, $user->idsServicesDechargeables(), true);
    }

    // Donne le même droit pour accepter et refuser.
    public function refuserTransfert(User $user, Courrier $courrier): bool
    {
        return $this->accepterTransfert($user, $courrier);
    }

    // Permet à l'accueil de confirmer la remise d'une ancienne décharge signée dès l'acceptation, avant la décharge de groupe ;
    // désormais, la signature de la personne qui reçoit l'original vaut remise.
    public function marquerOriginalRemis(User $user, Courrier $courrier): bool
    {
        if (! $user->hasPrivilege('courriers.marquer_original_remis') || ! $this->niveauSuffisant($user, $courrier)) {
            return false;
        }

        $transfert = $courrier->dernierTransfert;

        if ($transfert === null || ! $transfert->estAccepte() || $transfert->original_remis_le !== null || $transfert->reception_signee_le === null) {
            return false;
        }

        return ($user->hasPrivilege('courriers.transferer_tout') && $this->view($user, $courrier))
            || $transfert->transfere_par_id === $user->id
            || $courrier->estCreeParUtilisateur($user);
    }

    // Réserve le document de décharge à qui en a le privilège, en plus de la consultation du courrier.
    public function voirDecharge(User $user, Courrier $courrier): bool
    {
        return $user->hasPrivilege('courriers.voir_decharge') && $this->view($user, $courrier);
    }

    // Décharge de groupe : n'importe qui de l'entité qui a accepté le courrier, ou d'une unité placée sous elle, signe
    // à la réception de l'original papier ; la première signature verrouille la décharge.
    public function signerReceptionOriginal(User $user, Courrier $courrier): bool
    {
        if (! $user->hasPrivilege('courriers.signer_decharge') || ! $this->niveauSuffisant($user, $courrier)) {
            return false;
        }

        $transfert = $courrier->dernierTransfert;

        if ($transfert === null || ! $transfert->estAccepte() || $transfert->reception_signee_le !== null || $transfert->service_id === null) {
            return false;
        }

        // Réserve la signature à celui qui reçoit, jamais à celui qui a transféré ou remis l'original.
        if (in_array($user->id, [$transfert->transfere_par_id, $transfert->original_remis_par_id], true)) {
            return false;
        }

        return in_array((int) $transfert->service_id, $user->idsServicesDechargeables(), true);
    }

    // Masque le contenu tant que le service n'a pas accepté, sauf pour le créateur, l'agent qui a transféré et les profils « voir tout ».
    private function contenuAccessible(User $user, Courrier $courrier): bool
    {
        if ($courrier->statut !== 'en_cours_de_transfert') {
            return true;
        }

        return $user->hasPrivilege('courriers.voir_tout')
            || $courrier->estCreeParUtilisateur($user)
            || $courrier->dernierTransfert?->transfere_par_id === $user->id;
    }

    // Contrôle l'aperçu du document et les autres lectures de contenu, côté serveur.
    public function voirContenu(User $user, Courrier $courrier): bool
    {
        return $this->view($user, $courrier) && $this->contenuAccessible($user, $courrier);
    }

    // Ouvre la recherche et la liste à tout profil reconnu, et sépare l'impression du bordereau de la consultation.
    public function imprimerBordereau(User $user, Courrier $courrier): bool
    {
        return $user->hasPrivilege('courriers.imprimer_bordereau') && $this->view($user, $courrier);
    }

    // Permet la suppression logique d'un courrier non archivé, avec un motif tracé.
    public function delete(User $user, Courrier $courrier): bool
    {
        return $user->hasPrivilege('courriers.supprimer')
            && $courrier->statut !== 'archive'
            && $this->view($user, $courrier);
    }

    // Permet de numériser sans forcément enregistrer, et inversement.
    public function numeriser(User $user): bool
    {
        return $user->hasPrivilege('courriers.numeriser');
    }

    // Permet de re-numériser un courrier qu'on peut corriger.
    public function renumeriser(User $user, Courrier $courrier): bool
    {
        return $this->numeriser($user) && $this->update($user, $courrier);
    }

    // Réserve l'enregistrement confidentiel à son propre privilège.
    public function creerConfidentiel(User $user): bool
    {
        return $user->hasPrivilege('courriers.creer_confidentiel');
    }

    // Permet à la réceptionniste qui l'a enregistré d'imprimer l'accusé d'un courrier confidentiel, qui n'en montre ni l'objet ni le contenu.
    public function imprimerAccuseReception(User $user, Courrier $courrier): bool
    {
        // Exige le privilège d'impression de l'accusé.
        if (! $user->hasPrivilege('courriers.imprimer_accuse')) {
            return false;
        }

        if ($this->view($user, $courrier)) {
            return true;
        }

        return $user->hasPrivilege('courriers.voir_propre') && $courrier->estCreeParUtilisateur($user);
    }

    public function rechercher(User $user): bool
    {
        return $user->hasPrivilege('courriers.rechercher');
    }

    public function calendrier(User $user): bool
    {
        return $user->hasPrivilege('courriers.calendrier');
    }

    // Prévoit les privilèges des boutons « Importer » et « Exporter », pas encore fonctionnels.
    public function importer(User $user): bool
    {
        return $user->hasPrivilege('courriers.importer');
    }

    public function exporter(User $user): bool
    {
        return $user->hasPrivilege('courriers.exporter');
    }
}
