<?php

namespace Database\Seeders;

use App\Models\Privilege;
use App\Models\Profil;
use Illuminate\Database\Seeder;

// Crée le catalogue initial des privilèges et leurs assignations par défaut, l'administrateur les recevant tous.
class PrivilegeSeeder extends Seeder
{
    public function run(): void
    {
        // Associe chaque clé à son nom, sa description, son type et les profils assignés par défaut, l'administrateur les ayant déjà tous.
        $catalogue = [
            'courriers.creer' => ['Créer un courrier', 'Enregistrer un nouveau courrier entrant ou sortant.', 'ecriture', ['Agent']],
            'courriers.voir_tout' => ['Voir tous les courriers', 'Consulter n\'importe quel courrier, sans restriction de service ou de créateur.', 'lecture', []],
            'courriers.voir_service' => ['Voir les courriers de son service', 'Consulter les courriers du service dont on est responsable.', 'lecture', ['Responsable de service', 'DG']],
            'courriers.voir_propre' => ['Voir ses propres courriers', 'Consulter les courriers qu\'on a soi-même enregistrés.', 'lecture', ['Agent']],
            'courriers.voir_affecte' => ['Voir les courriers qui lui sont affectés', 'Consulter les courriers actuellement affectés à soi-même.', 'lecture', ['Collaborateur']],
            'courriers.modifier_tout' => ['Modifier tous les courriers', 'Corriger n\'importe quel enregistrement de courrier.', 'ecriture', []],
            'courriers.modifier_propre' => ['Modifier ses propres courriers', 'Corriger les courriers qu\'on a soi-même enregistrés.', 'ecriture', ['Agent']],
            'courriers.transferer_tout' => ['Transférer tous les courriers', 'Transférer n\'importe quel courrier entrant en attente vers le service concerné.', 'ecriture', []],
            'courriers.transferer_propre' => ['Transférer ses propres courriers', 'Transférer vers le service concerné les courriers entrants qu\'on a soi-même enregistrés.', 'ecriture', ['Agent']],
            // Donne au responsable du service destinataire l'acceptation et le refus du transfert, et au DG les mêmes droits qu'un chef d'entité.
            'courriers.accepter_transfert' => ['Accepter ou refuser un courrier transféré', 'Accepter (décharge numérotée) ou refuser avec un motif un courrier transféré à son service - son contenu reste masqué tant qu\'il n\'est pas accepté.', 'ecriture', ['Responsable de service', 'DG']],
            // Permet au responsable d'une entité de transmettre un courrier accepté à l'une de ses unités.
            'courriers.transmettre' => ['Transmettre un courrier à une unité rattachée', 'Transmettre un courrier accepté par son entité (ex. une Direction) à l\'une des unités placées directement sous elle, dont le chef le reçoit « À affecter ».', 'ecriture', ['Responsable de service', 'DG']],
            'courriers.marquer_original_remis' => ['Suivre la remise des originaux papier', 'Suivre, dans « Décharges », la remise des originaux papier aux services qui ont accepté leurs courriers.', 'ecriture', ['Agent']],
            // Décharge de groupe : n'importe qui de l'entité destinataire, ou d'une unité placée sous elle, signe à la réception de l'original.
            'courriers.signer_decharge' => ['Signer la décharge d\'un courrier reçu par son entité', 'Signer, à la réception de l\'original papier, la décharge d\'un courrier accepté par son entité ou par une entité dont elle dépend. Une seule signature par courrier : la première la verrouille.', 'ecriture', ['Collaborateur', 'Responsable de service', 'DG']],
            // Réserve le document de décharge à celui qui remet l'original (sa preuve de remise).
            'courriers.voir_decharge' => ['Voir et imprimer la décharge', 'Ouvrir et imprimer le document de décharge d\'un courrier qu\'on peut consulter : preuve de la remise de l\'original papier.', 'lecture', ['Agent']],
            // Vue d'ensemble des décharges de l'entité (signées par d'autres comprises), pour son responsable et ses membres.
            'courriers.voir_toutes_decharges' => ['Voir toutes les décharges de son entité', 'Dans « Décharges », afficher tous les courriers de son entité ou des entités qui en dépendent, y compris ceux déjà signés par d\'autres personnes (filtre « Tous »).', 'lecture', ['Responsable de service', 'DG', 'Collaborateur']],
            'courriers.archiver' => ['Archiver un courrier', 'Archivage manuel (Module 9 - fonctionnalité pas encore implémentée, ce privilège ne fait donc rien pour l\'instant, même pour Administrateur).', 'ecriture', []],
            // Permet l'emprunt de l'original d'un courrier archivé, donné par défaut au responsable de service.
            'courriers.emettre_decharge' => ['Émettre une décharge', 'Enregistrer l\'emprunt (et le retour) de l\'original physique d\'un courrier archivé.', 'ecriture', ['Responsable de service']],
            'courriers.affecter_tout' => ['Affecter tous les courriers', 'Affecter/réaffecter n\'importe quel courrier à un collaborateur.', 'ecriture', []],
            'courriers.affecter_service' => ['Affecter les courriers de son service', 'Affecter/réaffecter les courriers du service dont on est responsable.', 'ecriture', ['Responsable de service', 'DG']],
            'courriers.traiter_tout' => ['Traiter tous les courriers', 'Démarrer le traitement de n\'importe quel courrier.', 'ecriture', []],
            // Donne aussi au responsable de service le droit de traiter son propre courrier.
            'courriers.traiter_affecte' => ['Traiter les courriers qui lui sont affectés', 'Démarrer le traitement des courriers affectés à soi-même.', 'ecriture', ['Collaborateur', 'Responsable de service']],
            'courriers.valider_tout' => ['Valider tous les courriers', 'Valider/renvoyer/rejeter n\'importe quel courrier.', 'ecriture', []],
            'courriers.valider_service' => ['Valider les courriers de son service', 'Valider/renvoyer/rejeter les courriers du service dont on est responsable.', 'ecriture', ['Responsable de service', 'DG']],
            // Ajoute la signature DG et la trésorerie en option, à assigner au département qui en a besoin.
            'courriers.envoyer_signature_dg' => ['Envoyer un courrier en signature DG', 'Envoyer un courrier validé en signature DG avant clôture, au lieu de clôturer directement (ex. une facture).', 'ecriture', []],
            'courriers.dga_signer' => ['Signer un courrier (DG)', 'Signer un courrier reçu en attente de signature DG - clôturer directement, ou transmettre à la trésorerie pour un courrier de décaissement.', 'ecriture', ['DG']],
            'courriers.traiter_tresorerie' => ['Traiter un courrier en trésorerie', 'Clôturer un courrier de décaissement une fois transmis par la DG à la trésorerie.', 'ecriture', []],
            'courriers.rechercher' => ['Rechercher des courriers', 'Accéder à la recherche multi-critères (Module 8).', 'lecture', ['Responsable de service', 'Agent', 'Collaborateur', 'DG']],
            // Sépare l'entrée de menu « Mes courriers » de la recherche, pour l'agent.
            'courriers.menu_tous_les_courriers' => ['Voir « Tous les courriers » dans le menu', 'Afficher l\'entrée « Tous les courriers » dans le menu. La recherche de l\'en-tête (Ctrl+K) dépend de « Rechercher des courriers ».', 'lecture', ['Responsable de service', 'Collaborateur', 'DG']],
            // Donne un privilège aux boutons « Importer » et « Exporter », comme à la recherche.
            'courriers.importer' => ['Importer des courriers', 'Afficher le bouton "Importer" (en-tête de "Tous les courriers") - fonctionnalité à venir, aucun import de masse n\'existe encore.', 'ecriture', ['Responsable de service', 'Agent', 'Collaborateur', 'DG']],
            'courriers.exporter' => ['Exporter des courriers', 'Afficher le bouton "Exporter" (en-tête de "Tous les courriers") - fonctionnalité à venir, aucun export n\'existe encore (voir PRD.md, "export personnalisé" explicitement hors périmètre phase 1).', 'ecriture', ['Responsable de service', 'Agent', 'Collaborateur', 'DG']],
            'courriers.calendrier' => ['Voir le calendrier des échéances', 'Accéder à la vue calendrier des échéances SLA (Module 5/8).', 'lecture', ['Responsable de service', 'Agent', 'Collaborateur', 'DG']],
            'brouillons.utiliser_tout' => ['Utiliser tous les brouillons scannés', 'Reprendre/finaliser n\'importe quel document scanné en attente, pas seulement les siens.', 'ecriture', []],
            'regles_classement.gerer' => ['Gérer les règles de classement', 'Créer/modifier/supprimer les règles de classement automatique (Module 3).', 'administratif', []],
            // Permet à l'administrateur de gérer la liste des services sans développeur.
            'services.gerer' => ['Gérer les services', 'Créer/modifier/désactiver les services et directions (liste de référence, Module 1/3/6).', 'administratif', []],
            // Permet au chef de service et à ses collaborateurs de créer des dossiers, l'accès à un dossier étant défini par son créateur.
            'dossiers_classement.creer' => ['Créer un dossier de classement', 'Créer un dossier de classement personnalisé au sein de son service, en plus de l\'arborescence automatique (Module 3).', 'ecriture', ['Responsable de service', 'Collaborateur']],
            'dossiers_classement.armoires' => ['Gérer les armoires', 'Créer, modifier et supprimer les armoires de la vue « Armoires ».', 'administratif', ['Responsable de service']],
            'dossiers_classement.gerer_tout' => ['Gérer tous les dossiers de classement', 'Voir, renommer, gérer les droits d\'accès et supprimer n\'importe quel dossier de classement, pas seulement ceux qu\'on a soi-même créés.', 'administratif', []],
            'privileges.gerer' => ['Gérer les privilèges', 'Assigner les privilèges existants à un profil ou à un utilisateur (le catalogue lui-même est fixe depuis le 2026-09-21).', 'administratif', []],
            // Réserve les tâches du jour au collaborateur par défaut, un responsable pouvant les recevoir individuellement.
            'dashboard.taches_du_jour' => ['Voir les tâches du jour', 'Afficher l\'aperçu de la file d\'attente du jour ("Tâches du jour") sur le tableau de bord.', 'lecture', ['Collaborateur']],
            // Donne les privilèges de gestion de l'organigramme, la gestion de la structure couvrant les autres.
            'organisation.view' => ['Voir l\'organisation', 'Consulter la structure organisationnelle (sites, départements, services, sous-services).', 'lecture', []],
            'organisation.create' => ['Créer une entité organisationnelle', 'Ajouter un site, un département, un service ou un sous-service.', 'ecriture', []],
            'organisation.update' => ['Modifier une entité organisationnelle', 'Renommer, déplacer ou modifier les informations d\'une entité existante.', 'ecriture', []],
            'organisation.deactivate' => ['Activer/désactiver une entité organisationnelle', 'Basculer le statut actif/inactif - aucune suppression physique n\'est possible (spec Organisation).', 'ecriture', []],
            'organisation.manage_users' => ['Gérer les utilisateurs d\'une entité organisationnelle', 'Rattacher/retirer un utilisateur, changer son rôle au sein d\'une entité.', 'ecriture', []],
            'organisation.manage_structure' => ['Gérer toute la structure organisationnelle', 'Équivalent à create+update+deactivate combinés, pour une délégation globale sans devoir assigner les 3 clés séparément.', 'administratif', []],
            // Intérim d'un chef absent : le représentant accepte et affecte à sa place, avec ses droits, pour cette entité seulement.
            'organisation.representants' => ['Désigner le représentant d\'un chef absent', 'Pendant l\'absence du chef d\'une entité (congé…), désigner la personne qui accepte, refuse et affecte les courriers à sa place jusqu\'à son retour.', 'administratif', []],
            // Pilote chaque entrée de menu par un privilège, donné aux profils qui la voyaient déjà.
            'dashboard.voir' => ['Voir le tableau de bord', 'Accéder au tableau de bord (page d\'accueil après connexion).', 'lecture', ['Agent', 'DG', 'Responsable de service', 'Collaborateur']],
            'courriers.numeriser' => ['Numériser un courrier', 'Accéder à "Numérisation & OCR" (scan d\'abord, dossier surveillé) et re-numériser un courrier existant.', 'ecriture', ['Agent']],
            'courriers.creer_confidentiel' => ['Enregistrer un courrier confidentiel', 'Enregistrer un pli confidentiel sans l\'ouvrir ni le scanner (nom sur l\'enveloppe uniquement).', 'ecriture', ['Agent']],
            'dossiers_classement.archives' => ['Consulter les archives', 'Afficher l\'entrée "Archives" (courriers archivés) dans Dossiers & Archives.', 'lecture', ['Agent', 'DG', 'Responsable de service', 'Collaborateur']],
            'utilisateurs.gerer' => ['Gérer les comptes utilisateurs', 'Accéder à "Utilisateurs & Accès" : coordonnées, activation, réinitialisation du mot de passe, destinataires de transfert. Créer un compte ou changer profil, niveau, périmètre et permissions exige EN PLUS "Gérer les privilèges".', 'administratif', []],
            'statistiques.consulter' => ['Consulter les statistiques', 'Accéder à "Dashboard statistiques" : volumes, délais et retards des courriers, limités à son périmètre de services.', 'lecture', ['DG', 'Responsable de service']],
            'statistiques.rapports' => ['Exporter les analyses', 'Exporter en PDF ou en Excel les chiffres de la page "Statistiques".', 'lecture', ['DG', 'Responsable de service']],
            // Donne un privilège par famille de rapports, à l'administrateur par défaut.
            'statistiques.rapports_courriers' => ['Rapports : courriers', 'Générer les rapports de listing des courriers (liste, en retard, en attente, urgents, traités, archivés).', 'lecture', []],
            'statistiques.rapports_transferts' => ['Rapports : transferts', 'Générer les rapports des transferts de courriers aux services.', 'lecture', []],
            'statistiques.rapports_affectations' => ['Rapports : affectations', 'Générer le rapport des affectations de courriers aux collaborateurs.', 'lecture', []],
            'statistiques.rapports_decharges' => ['Rapports : décharges', 'Générer les rapports des décharges (remise de l\'original, signature de la réception) et des emprunts d\'archives.', 'lecture', []],
            'statistiques.rapports_dossiers' => ['Rapports : dossiers de classement', 'Générer le rapport des dossiers de classement accessibles.', 'lecture', []],
            'administration.automatisation' => ['Gérer l\'automatisation', 'Accéder à "Automatisation" (page à venir).', 'administratif', []],
            // Tient la description à jour, la page n'étant plus un espace réservé.
            'administration.sla' => ['Gérer les paramètres système', 'Accéder à "Paramètres système" (numéro de référence, délais SLA par type, listes de référence).', 'administratif', []],
            // Réserve la configuration du dossier surveillé à l'administrateur.
            'administration.dossier_surveille' => ['Configurer le dossier surveillé', 'Accéder à "Dossier surveillé" : choisir le dossier de scan d\'un poste, démarrer ou arrêter l\'import automatique.', 'administratif', []],
            'administration.audit' => ['Consulter la sécurité et l\'audit', 'Accéder à "Sécurité & Audit" : journal des consultations, intégrité des fichiers, conservation des archives, état du planificateur et de la sauvegarde.', 'administratif', []],
            'administration.maintenance' => ['Lancer la maintenance', 'Dans "Moniteur d\'erreurs" : vider les caches, recompiler les vues, optimiser, redémarrer les workers, relancer ou supprimer les tâches en échec.', 'administratif', []],
            'administration.erreurs' => ['Consulter le moniteur d\'erreurs', 'Accéder à "Moniteur d\'erreurs" : exceptions et erreurs HTTP de la plateforme, avec leur trace.', 'administratif', []],
            // Conformité de l'archivage.
            'courriers.voir_consultations' => ['Voir le journal des consultations', 'Voir qui a ouvert la fiche ou consulté les documents d\'un courrier, et quand.', 'lecture', []],
            'archives.gerer_conservation' => ['Gérer la conservation des archives', 'Fixer les durées de conservation, prolonger, placer sous gel juridique et détruire (avec motif) les archives arrivées à échéance.', 'administratif', []],
            'general.notifications' => ['Voir les notifications', 'Afficher le menu "Notifications" et la cloche de la barre supérieure.', 'lecture', ['Agent', 'DG', 'Responsable de service', 'Collaborateur']],
            // Réserve les réglages de notification à l'administrateur.
            'general.choisir_canaux_notification' => ['Choisir ses canaux de notification', 'Afficher et modifier ses interrupteurs E-mail / Application (Paramètres › Notifications). Sans ce privilège, les canaux suivent les réglages de l\'administrateur (Paramètres système) ; le rythme des rappels de courrier en retard reste réglable par tous.', 'ecriture', []],
            // Sépare les actions sur un courrier de la simple consultation, la suppression étant nouvelle.
            'courriers.imprimer_bordereau' => ['Imprimer le bordereau', 'Générer le bordereau PDF d\'un courrier qu\'on peut consulter.', 'lecture', ['Agent', 'DG', 'Responsable de service', 'Collaborateur']],
            'courriers.supprimer' => ['Supprimer un courrier', 'Suppression logique (jamais physique, Règle n°5) avec motif obligatoire, tracée dans l\'historique ; impossible sur un courrier archivé.', 'administratif', []],
            // Ajoute un privilège par action ou lecture, donné aux profils qui pouvaient déjà la faire, dont le chronomètre de traitement.
            'courriers.fixer_delai' => ['Fixer le délai de traitement', 'Définir ou modifier (motif obligatoire) le délai du chronomètre de traitement d\'un courrier, dans sa portée d\'affectation.', 'ecriture', ['Responsable de service']],
            'courriers.reaffecter' => ['Réaffecter un courrier', 'Changer le collaborateur affecté (motif obligatoire), dans sa portée d\'affectation.', 'ecriture', ['Responsable de service', 'DG']],
            // Permet à un responsable qui s'est affecté un courrier de soumettre sa propre réponse pour validation.
            'courriers.soumettre_validation' => ['Soumettre pour validation', 'Envoyer sa réponse/action au responsable pour validation.', 'ecriture', ['Collaborateur', 'Responsable de service']],
            'courriers.renvoyer_correction' => ['Renvoyer pour correction', 'Refuser une soumission et la renvoyer au collaborateur (motif obligatoire).', 'ecriture', ['Responsable de service', 'DG']],
            'courriers.rejeter' => ['Rejeter un courrier', 'Clore un courrier comme rejeté (motif obligatoire).', 'ecriture', ['Responsable de service', 'DG']],
            'courriers.mettre_en_attente' => ['Mettre en attente d\'information', 'Suspendre le traitement en attendant une pièce ou une information (motif obligatoire).', 'ecriture', ['Collaborateur', 'Responsable de service']],
            'courriers.reprendre' => ['Reprendre le traitement', 'Relancer le traitement d\'un courrier mis en attente.', 'ecriture', ['Collaborateur', 'Responsable de service']],
            'courriers.relancer' => ['Relancer la personne affectée', 'Envoyer un rappel (application et e-mail) à la personne affectée à un courrier en cours, avec un message facultatif, tracé dans l\'historique.', 'ecriture', ['Responsable de service', 'DG']],
            // Classement et contenu.
            'courriers.classer' => ['Classer un courrier dans un dossier', 'Ranger/retirer un courrier consultable dans un dossier de classement (unitaire ou en masse).', 'ecriture', ['Agent', 'DG', 'Responsable de service', 'Collaborateur']],
            'courriers.valider_classement' => ['Valider la proposition de classement', 'Accepter ou ignorer le type/service proposé automatiquement (Module 3).', 'ecriture', ['Agent']],
            'courriers.gerer_mots_cles' => ['Gérer les mots-clés', 'Ajouter ou retirer des mots-clés sur un courrier.', 'ecriture', ['Agent']],
            // Lectures.
            'courriers.voir_historique' => ['Voir l\'historique', 'Afficher l\'onglet "Historique" (journal immuable des actions) d\'un courrier consultable.', 'lecture', ['Agent', 'DG', 'Responsable de service', 'Collaborateur']],
            'courriers.voir_texte_ocr' => ['Voir le texte extrait (OCR)', 'Afficher le texte extrait du document et rechercher dans ce contenu.', 'lecture', ['Agent', 'DG', 'Responsable de service', 'Collaborateur']],
            'courriers.voir_pieces_jointes' => ['Voir les pièces jointes', 'Afficher la liste des pièces jointes d\'un courrier consultable et les consulter en aperçu sécurisé (filigrané, jamais téléchargeables).', 'lecture', ['Agent', 'DG', 'Responsable de service', 'Collaborateur']],
            // Contrôle la visibilité du bloc de numérisation, d'OCR et de classement de la fiche.
            'courriers.voir_traitement_document' => ['Voir le traitement du document (OCR/Classement)', 'Afficher le statut OCR, la proposition de classement automatique et les mots-clés d\'un courrier consultable.', 'lecture', ['Agent', 'DG', 'Responsable de service', 'Collaborateur']],
            // Donne un privilège aux boutons « Répondre » et « Créer une note », pas encore fonctionnels.
            'courriers.repondre' => ['Répondre à un courrier', 'Afficher le bouton "Répondre" (Actions rapides) - fonctionnalité à venir, aucune réponse distincte de l\'historique n\'existe encore.', 'ecriture', ['Agent', 'DG', 'Responsable de service', 'Collaborateur']],
            'courriers.creer_note' => ['Créer une note', 'Afficher le bouton "Créer une note" (Actions rapides) - fonctionnalité à venir, aucun modèle de note distinct de l\'historique n\'existe encore.', 'ecriture', ['Agent', 'DG', 'Responsable de service', 'Collaborateur']],
            // Remplace la clé unique par une clé par carte du tableau de bord, avec les mêmes profils par défaut.
            'courriers.voir_carte_total' => ['Voir la carte "Total courriers"', 'Afficher la carte "Total courriers" de "Tous les courriers".', 'lecture', ['Agent', 'DG', 'Responsable de service', 'Collaborateur']],
            'courriers.voir_carte_en_traitement' => ['Voir la carte "En traitement"', 'Afficher la carte "En traitement" de "Tous les courriers".', 'lecture', ['Agent', 'DG', 'Responsable de service', 'Collaborateur']],
            'courriers.voir_carte_termines' => ['Voir la carte "Terminés"', 'Afficher la carte "Terminés" de "Tous les courriers".', 'lecture', ['Agent', 'DG', 'Responsable de service', 'Collaborateur']],
            'courriers.voir_carte_en_erreur' => ['Voir la carte "En erreur"', 'Afficher la carte "En erreur" (échec OCR) de "Tous les courriers".', 'lecture', ['Agent', 'DG', 'Responsable de service', 'Collaborateur']],
            'courriers.voir_enregistres' => ['Voir "Courriers enregistrés"', 'Accéder à la page "Courriers enregistrés" (courriers entrants par sous-statut de transfert).', 'lecture', ['Agent', 'DG', 'Responsable de service', 'Collaborateur']],
            'courriers.voir_mes_courriers' => ['Voir "Mes courriers"', 'Accéder à la page "Mes enregistrements" (ses propres courriers entrants).', 'lecture', ['Agent']],
            // Donne l'accès aux plis confidentiels reçus, et la consultation des courriers transférés par la DG.
            'courriers.voir_transferes' => ['Voir les courriers qu\'on a transférés', 'Consulter les courriers dont on a validé le service (DGA/ADJ), après leur transfert - lecture seule.', 'lecture', ['DG']],
            'courriers.voir_confidentiel_recu' => ['Voir les plis confidentiels reçus', 'Consulter un courrier confidentiel (jamais ouvert) envoyé directement à soi-même par la réception.', 'lecture', ['DG', 'Responsable de service']],
            'courriers.cloturer_confidentiel' => ['Marquer un pli confidentiel comme remis', 'Clore un pli confidentiel reçu une fois remis/traité ; il est ensuite archivé automatiquement.', 'ecriture', ['DG', 'Responsable de service']],
            'courriers.imprimer_accuse' => ['Imprimer l\'accusé de réception', 'Générer l\'accusé de réception d\'un courrier confidentiel.', 'lecture', ['Agent', 'DG', 'Responsable de service', 'Collaborateur']],
            // Donne une clé à chaque carte du tableau de bord, avec les mêmes profils par défaut que l'ancienne clé unique.
            'dashboard.courrier_entrant' => ['Voir "Courrier entrant"', 'Afficher la carte "Courrier entrant" (aujourd\'hui vs hier) du tableau de bord.', 'lecture', ['Agent', 'DG', 'Responsable de service', 'Collaborateur']],
            'dashboard.courrier_sortant' => ['Voir "Courrier sortant"', 'Afficher la carte "Courrier sortant" (aujourd\'hui vs hier) du tableau de bord.', 'lecture', ['Agent', 'DG', 'Responsable de service', 'Collaborateur']],
            'dashboard.en_attente' => ['Voir "En attente de traitement"', 'Afficher la carte "En attente de traitement" du tableau de bord.', 'lecture', ['Agent', 'DG', 'Responsable de service', 'Collaborateur']],
            'dashboard.urgents' => ['Voir "Courriers urgents"', 'Afficher la carte "Courriers urgents" du tableau de bord.', 'lecture', ['Agent', 'DG', 'Responsable de service', 'Collaborateur']],
            'dashboard.en_retard' => ['Voir "En retard"', 'Afficher la carte "En retard" (dépassement SLA) du tableau de bord.', 'lecture', ['Agent', 'DG', 'Responsable de service', 'Collaborateur']],
            // Ajoute la carte « À affecter », sans l'agent par défaut.
            'dashboard.non_transferes' => ['Voir "À affecter"', 'Afficher la carte "À affecter" (courriers acceptés par le service, pas encore affectés) du tableau de bord.', 'lecture', ['DG', 'Responsable de service', 'Collaborateur']],
            // Reprend les trois onglets de « Mes courriers » en cartes, une clé chacune.
            'dashboard.mes_a_transferer' => ['Voir "À transférer"', 'Afficher la carte "À transférer" (ses courriers enregistrés, pas encore envoyés à un service) du tableau de bord.', 'lecture', ['Agent']],
            'dashboard.mes_en_attente_acceptation' => ['Voir "En attente d\'acceptation"', 'Afficher la carte "En attente d\'acceptation" (ses courriers transférés, pas encore acceptés par le service) du tableau de bord.', 'lecture', ['Agent']],
            'dashboard.mes_acceptes' => ['Voir "Acceptés"', 'Afficher la carte "Acceptés" (ses courriers acceptés par le service, avec les originaux papier à remettre) du tableau de bord.', 'lecture', ['Agent']],
            'dashboard.derniers_courriers' => ['Voir les derniers courriers', 'Afficher la liste "Derniers courriers enregistrés" du tableau de bord.', 'lecture', ['Agent', 'DG', 'Responsable de service', 'Collaborateur']],
            'dashboard.delai_moyen' => ['Voir le délai moyen de traitement', 'Afficher la carte "Délai moyen de traitement" (toute l\'entreprise avec "Voir tous les courriers", sinon ses services).', 'lecture', ['Responsable de service']],
            // Donne un privilège aux cartes « Notifications » et « Calendrier » du panneau latéral.
            'dashboard.notifications' => ['Voir la carte Notifications', 'Afficher la carte "Notifications" du tableau de bord (panneau latéral).', 'lecture', ['Agent', 'DG', 'Responsable de service', 'Collaborateur']],
            // Dossiers de classement.
            'dossiers_classement.voir' => ['Voir les dossiers de classement', 'Accéder à "Dossiers & Archives" (seuls les dossiers créés, dirigés ou partagés restent visibles).', 'lecture', ['Agent', 'DG', 'Responsable de service', 'Collaborateur']],
            'dossiers_classement.modifier' => ['Renommer / déplacer ses dossiers', 'Renommer ou déplacer un dossier qu\'on a créé.', 'ecriture', ['Responsable de service', 'Collaborateur']],
            'dossiers_classement.partager' => ['Partager ses dossiers', 'Définir qui a accès à un dossier qu\'on a créé.', 'ecriture', ['Responsable de service', 'Collaborateur']],
            'dossiers_classement.supprimer' => ['Supprimer ses dossiers', 'Supprimer un dossier vide qu\'on a créé.', 'ecriture', ['Responsable de service', 'Collaborateur']],
            // Règles de classement et profils.
            'regles_classement.voir' => ['Voir les règles de classement', 'Consulter la page "Référentiels (règles de classement)" sans pouvoir la modifier.', 'lecture', []],
            'regles_classement.reanalyser' => ['Réanalyser les courriers', 'Relancer la classification automatique sur les courriers existants.', 'administratif', []],
            'profils.creer' => ['Créer un profil', 'Créer un nouveau profil sur la page "Profils".', 'administratif', []],
            'general.aide' => ['Voir l\'aide', 'Afficher le menu "Aide / Documentation" et le bouton d\'aide de la barre supérieure.', 'lecture', ['Agent', 'DG', 'Responsable de service', 'Collaborateur']],
        ];

        $profils = Profil::pluck('id', 'nom');

        // N'assigne les profils par défaut qu'à la création du privilège, pour ne pas effacer les choix faits depuis l'interface, et met à jour le texte du catalogue à chaque passage.
        foreach ($catalogue as $cle => [$nom, $description, $type, $nomsProfils]) {
            $privilege = Privilege::updateOrCreate(['cle' => $cle], ['nom' => $nom, 'description' => $description, 'type' => $type]);

            if (! $privilege->wasRecentlyCreated) {
                continue;
            }

            $nomsProfils = array_unique([...$nomsProfils, 'Administrateur']);
            $idsProfils = collect($nomsProfils)->map(fn ($nomProfil) => $profils[$nomProfil] ?? null)->filter()->values();

            $privilege->profils()->syncWithoutDetaching($idsProfils);
        }

        // Supprime l'ancienne clé du tableau de bord, remplacée par une clé par carte.
        Privilege::where('cle', 'dashboard.statistiques')->delete();
        // Supprime l'ancienne clé des statistiques, remplacée par une clé par carte.
        Privilege::where('cle', 'courriers.voir_statistiques')->delete();
        // Supprime la clé de la file d'attente, dont la page n'existe plus.
        Privilege::where('cle', 'courriers.voir_file_attente')->delete();
        // Supprime la clé du calendrier décoratif du tableau de bord.
        Privilege::where('cle', 'dashboard.calendrier')->delete();
        // Supprime les clés du routage DGA, qui n'existe plus.
        Privilege::whereIn('cle', ['courriers.voir_dga', 'courriers.dga_valider_service', 'courriers.envoyer_direct_service', 'administration.delegation_dga'])->delete();
        // Supprime la clé de téléchargement, un document se consultant en aperçu sécurisé.
        Privilege::where('cle', 'courriers.telecharger')->delete();
        // Supprime la clé des workflows, dont l'entrée de menu « à venir » a été retirée.
        Privilege::where('cle', 'administration.workflows')->delete();
    }
}
