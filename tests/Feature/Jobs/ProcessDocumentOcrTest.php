<?php

namespace Tests\Feature\Jobs;

use App\Events\OcrTermine;
use App\Jobs\ProcessDocumentOcr;
use App\Models\Courrier;
use App\Models\CourrierHistorique;
use App\Models\Parametre;
use App\Models\Service;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use RuntimeException;
use Tests\TestCase;

class ProcessDocumentOcrTest extends TestCase
{
    use RefreshDatabase;

    private function courrierScanne(): Courrier
    {
        return Courrier::create([
            'numero_reference' => 'GEC-'.now()->year.'-TST-000001',
            'sens' => 'entrant',
            'date_mouvement' => now(),
            'objet' => 'Courrier de test',
            'type_document' => 'Lettre',
            'mode_reception' => 'depot_physique',
            'service_id' => Service::factory()->create(['code' => 'TST'])->id,
            'fichier_path' => 'courriers/'.now()->year.'/TST/GEC-'.now()->year.'-TST-000001.pdf',
            'ocr_statut' => 'en_cours',
        ]);
    }

    private function tsv(array $lignes): string
    {
        $entete = "level\tpage_num\tblock_num\tpar_num\tline_num\tword_num\tleft\ttop\twidth\theight\tconf\ttext";

        return $entete."\n".implode("\n", $lignes)."\n";
    }

    public function test_le_tsv_est_reconstruit_en_lignes_et_paragraphes_avec_une_confiance_moyenne(): void
    {
        $tsv = $this->tsv([
            "1\t1\t0\t0\t0\t0\t0\t0\t1000\t1000\t-1\t",
            "5\t1\t1\t1\t1\t1\t10\t10\t50\t20\t96\tHeure/Time",
            "5\t1\t1\t1\t1\t2\t70\t10\t50\t20\t90\t04:00",
            "5\t1\t1\t1\t2\t1\t10\t40\t50\t20\t80\tAller/Retour",
            "5\t1\t2\t1\t1\t1\t10\t100\t50\t20\t70\tBagage",
            "5\t1\t2\t1\t1\t2\t70\t100\t50\t20\t-1\t",
            "5\t1\t2\t1\t1\t3\t130\t100\t50\t20\t60\t   ",
        ]);

        [$texte, $confiance] = ProcessDocumentOcr::extraireTexteEtConfiance($tsv);

        $this->assertSame("Heure/Time 04:00\nAller/Retour\n\nBagage", $texte);
        $this->assertSame(84, $confiance); // Moyenne de 96, 90, 80 et 70.
    }

    public function test_un_tsv_sans_mot_donne_un_texte_vide_et_aucune_confiance(): void
    {
        [$texte, $confiance] = ProcessDocumentOcr::extraireTexteEtConfiance($this->tsv([
            "1\t1\t0\t0\t0\t0\t0\t0\t1000\t1000\t-1\t",
        ]));

        $this->assertSame('', $texte);
        $this->assertNull($confiance);

        [$texte, $confiance] = ProcessDocumentOcr::extraireTexteEtConfiance('');

        $this->assertSame('', $texte);
        $this->assertNull($confiance);
    }

    public function test_un_seuil_de_confiance_filtre_les_mots_les_moins_fiables(): void
    {
        // Vérifie qu'un seuil élevé ne garde que les mots fiables de la passe inversée, sans changer le comportement par défaut.
        $tsv = $this->tsv([
            "5\t1\t1\t1\t1\t1\t0\t0\t50\t20\t96\tRC/YAO/2022/B/1207",
            "5\t1\t1\t1\t1\t2\t60\t0\t50\t20\t20\tbruit",
            "5\t1\t2\t1\t1\t1\t0\t50\t50\t20\t85\tNIU",
        ]);

        [$texteSansSeuil] = ProcessDocumentOcr::extraireTexteEtConfiance($tsv);
        $this->assertSame("RC/YAO/2022/B/1207 bruit\n\nNIU", $texteSansSeuil);

        [$texteAvecSeuil] = ProcessDocumentOcr::extraireTexteEtConfiance($tsv, seuilConfianceMot: 70);
        $this->assertSame("RC/YAO/2022/B/1207\n\nNIU", $texteAvecSeuil);
    }

    public function test_le_motif_qualite_distingue_absence_de_texte_et_confiance_faible(): void
    {
        $this->assertStringContainsString('Aucun texte', ProcessDocumentOcr::motifQualite('abc', null));
        $this->assertStringContainsString('confiance faible (40 %', ProcessDocumentOcr::motifQualite(str_repeat('mot ', 20), 40));
    }

    // Lit désormais les seuils depuis les paramètres, anciennes constantes.
    public function test_les_seuils_qualite_sont_configurables(): void
    {
        Parametre::actuel()->update(['ocr_confiance_minimale' => 90, 'ocr_longueur_minimale_texte' => 100]);
        Parametre::invaliderCache();

        $this->assertSame(90, ProcessDocumentOcr::confianceMinimale());
        $this->assertSame(100, ProcessDocumentOcr::longueurMinimaleTexte());
        $this->assertStringContainsString('minimum 90 %', ProcessDocumentOcr::motifQualite(str_repeat('mot ', 30), 80));
    }

    public function test_le_numero_de_tampon_est_detecte_de_facon_indicative(): void
    {
        // Vérifie le format réel du tampon : jour, mois abrégé, année sur deux chiffres et heure avec secondes.
        $texte = "NSIA ASSURANCES\n21 JUIL '26 10:26:48-1789553\n\nObjet : réclamation sinistre auto";

        $this->assertSame(
            "NSIA ASSURANCES 21 JUIL '26 10:26:48-1789553",
            ProcessDocumentOcr::extraireNumeroTampon($texte),
        );
    }

    public function test_le_numero_de_tampon_est_detecte_avec_un_mois_sur_trois_lettres(): void
    {
        $texte = "NSIA ASSURANCES\n27 JUL '26 13:14:34-1789067";

        $this->assertSame(
            "NSIA ASSURANCES 27 JUL '26 13:14:34-1789067",
            ProcessDocumentOcr::extraireNumeroTampon($texte),
        );
    }

    public function test_labsence_de_tampon_reconnaissable_ne_produit_aucune_suggestion(): void
    {
        $this->assertNull(ProcessDocumentOcr::extraireNumeroTampon('Lettre ordinaire sans tampon d\'entrée.'));
        $this->assertNull(ProcessDocumentOcr::extraireNumeroTampon(''));
    }

    public function test_lobjet_est_extrait_apres_la_mention_objet(): void
    {
        $this->assertSame(
            'Défis Actuels',
            ProcessDocumentOcr::extraireObjet("Yaoundé, le 07 Janvier 2026\n\nObjet : Défis Actuels\n\nMonsieur,"),
        );
        $this->assertSame('Réclamation sinistre auto', ProcessDocumentOcr::extraireObjet("Objet: Réclamation sinistre auto\nSuite..."));
        $this->assertNull(ProcessDocumentOcr::extraireObjet('Lettre sans mention explicite de son objet.'));
        $this->assertNull(ProcessDocumentOcr::extraireObjet(null));
        $this->assertNull(ProcessDocumentOcr::extraireObjet(''));
    }

    public function test_lobjet_est_extrait_apres_la_mention_concerne(): void
    {
        // Accepte « Concerne » comme synonyme administratif d'« Objet ».
        $this->assertSame(
            "Accompagnement dans la mise en place d'une solution informatique",
            ProcessDocumentOcr::extraireObjet("Concerne : Accompagnement dans la mise en place d'une solution informatique\n\nMonsieur,"),
        );
    }

    public function test_lobjet_recolle_la_ligne_suivante_quand_elle_se_termine_par_une_conjonction(): void
    {
        // Vérifie qu'un objet coupé après « OU » par la largeur de la page est recollé.
        $this->assertSame(
            'ACCOMPAGNEMENT DANS LA MISE EN PLACE DES SOLUTIONS INFORMATIQUES, DEMATERIALISATION OU DIGITALISATION DES PROCESSUS METIERS.',
            ProcessDocumentOcr::extraireObjet(
                "Concerne : ACCOMPAGNEMENT DANS LA MISE EN PLACE DES SOLUTIONS INFORMATIQUES, DEMATERIALISATION OU\n"
                .'DIGITALISATION DES PROCESSUS METIERS.',
            ),
        );

        // Vérifie qu'une ligne suivante qui n'est pas une continuation n'est pas recollée.
        $this->assertSame(
            'Réclamation sinistre auto',
            ProcessDocumentOcr::extraireObjet("Objet: Réclamation sinistre auto\nSuite..."),
        );
    }

    public function test_lobjet_recolle_la_ligne_suivante_quand_les_deux_sont_tout_en_majuscules(): void
    {
        // Vérifie qu'un objet en majuscules qui continue sur une ligne en majuscules est recollé.
        $this->assertSame(
            'OFFRE SPECIALE DE DEUX MOIS SDG DE CONNEXION INTERNET PAR FIBRE OPTIQUE GRATUITE',
            ProcessDocumentOcr::extraireObjet(
                "N/Réf : 0041/CDS/CSMC/08-2024\nObjet : OFFRE SPECIALE DE DEUX MOIS SDG\n"
                ."DE CONNEXION INTERNET PAR FIBRE OPTIQUE GRATUITE\nMonsieur le Directeur Général,",
            ),
        );

        // Vérifie qu'on n'avale pas la formule d'appel qui suit.
        $this->assertStringNotContainsString(
            'Monsieur',
            ProcessDocumentOcr::extraireObjet(
                "Objet : OFFRE SPECIALE DE DEUX MOIS SDG\nDE CONNEXION INTERNET PAR FIBRE OPTIQUE GRATUITE\nMonsieur le Directeur Général,",
            ),
        );
    }

    public function test_lobjet_est_extrait_du_paragraphe_precedant_la_formule_dappel_sans_mention_objet(): void
    {
        // Vérifie qu'un intitulé sans mot « Objet » est repris et recollé sur sa ligne suivante.
        $this->assertSame(
            'Optimisez votre bureau avec nos fournitures connectées et systèmes de surveillance avancés.',
            ProcessDocumentOcr::extraireObjet(
                "Yaoundé, le 07 Janvier 2026\n\nA\nMonsieur le Directeur Général\nNSIA ASSURANCE\nYaoundé\n\n"
                ."Solutions innovantes : Optimisez votre bureau avec nos fournitures connectées et systèmes de\nsurveillance avancés.\n\n"
                ."Monsieur le Directeur Général,\n\nNous vous prions d'accorder une attention particulière à l'étude de notre offre.",
            ),
        );
    }

    public function test_un_libelle_hors_du_paragraphe_juste_avant_nest_pas_confondu_avec_lobjet(): void
    {
        // Vérifie que le repli se limite au paragraphe qui précède la formule d'appel.
        $this->assertNull(ProcessDocumentOcr::extraireObjet(
            "Contacts : 655 12 34 56\n\nCher client,\n\nVoici notre catalogue.\n\nMonsieur le Directeur,\n\nNous avons le plaisir...",
        ));
    }

    public function test_le_destinataire_est_extrait_de_la_mention_a_lattention_de(): void
    {
        $this->assertSame(
            'Monsieur le Responsable RH',
            ProcessDocumentOcr::extraireDestinataire("À l'attention de Monsieur le Responsable RH\n\nObjet : Candidature"),
        );
        $this->assertSame('Madame la Directrice', ProcessDocumentOcr::extraireDestinataire("A l'attention de : Madame la Directrice"));
    }

    public function test_le_destinataire_est_extrait_de_la_civilite_suivie_dun_titre(): void
    {
        $this->assertSame(
            'Monsieur Le Directeur Général de NSIA Assurances',
            ProcessDocumentOcr::extraireDestinataire("Mardi le 21 Juillet 2026\n\nMonsieur Le Directeur Général de NSIA Assurances\n\nObjet : Défis Actuels\n\nMonsieur,"),
        );
    }

    public function test_le_destinataire_est_extrait_du_bloc_adresse_introduit_par_a_isole(): void
    {
        // Vérifie le « A » isolé suivi du bloc d'adresse sur plusieurs lignes.
        $this->assertSame(
            "Monsieur le Directeur Général\nNSIA ASSURANCE\nYaoundé",
            ProcessDocumentOcr::extraireDestinataire(
                "Yaoundé, le 07 Janvier 2026\n\nA\nMonsieur le Directeur Général\nNSIA ASSURANCE\nYaoundé\n\nSolutions innovantes : Optimisez votre bureau.",
            ),
        );
    }

    public function test_le_destinataire_est_extrait_de_a_ou_a_accentue_suivi_de_la_civilite_sur_la_meme_ligne(): void
    {
        // Vérifie la convention « À Monsieur » directement, sans « à l'attention de ».
        $this->assertSame(
            'Monsieur le Directeur Général de NSIA Assurances',
            ProcessDocumentOcr::extraireDestinataire("A Monsieur le Directeur Général de NSIA Assurances\n\nObjet : Test"),
        );
        $this->assertSame(
            'Monsieur le Directeur des Sinistres',
            ProcessDocumentOcr::extraireDestinataire("À Monsieur le Directeur des Sinistres\n\nObjet : Test"),
        );
    }

    public function test_un_a_isole_non_suivi_dune_civilite_nest_pas_confondu_avec_un_marqueur_dadresse(): void
    {
        // Vérifie qu'un « A » seul sans civilité n'est pas pris pour un marqueur d'adresse.
        $this->assertNull(ProcessDocumentOcr::extraireDestinataire("A\nCeci n'est pas une adresse\nautre ligne"));
    }

    public function test_la_civilite_suivie_dun_titre_en_minuscule_est_reconnue(): void
    {
        // Vérifie qu'un titre en minuscules est reconnu.
        $this->assertSame(
            'Monsieur le Directeur Général',
            ProcessDocumentOcr::extraireDestinataire("Objet : Test\n\nMonsieur le Directeur Général,\n\nNous avons le plaisir..."),
        );
    }

    public function test_a_lattention_de_ne_capture_plus_toute_la_phrase_quand_le_marqueur_est_en_milieu_de_texte(): void
    {
        // Vérifie que le marqueur au milieu d'une phrase s'arrête à la première virgule ou au premier point.
        $this->assertSame(
            'Madame la Chargée du dossier',
            ProcessDocumentOcr::extraireDestinataire(
                'Je vous saurais gré de bien vouloir faire suivre ce dossier à l\'attention de '
                .'Madame la Chargée du dossier, comme convenu lors de notre entretien téléphonique du 05 août dernier.',
            ),
        );
    }

    public function test_une_formule_dintroduction_nest_pas_avalee_dans_le_nom_via_le_motif_suffixe(): void
    {
        // Vérifie qu'une formule d'introduction comme « L'entreprise » est retirée du nom.
        $this->assertSame(
            'CDS Technologies Sarl',
            ProcessDocumentOcr::extraireExpediteurOrganisation(
                "L'entreprise CDS Technologies Sarl, spécialiste dans l'ingénierie des services.",
            ),
        );

        // Vérifie que toutes les formules d'introduction sont retirées, la forme juridique restant.
        $this->assertSame(
            'TransCam Logistique Sarl',
            ProcessDocumentOcr::extraireExpediteurOrganisation('La société TransCam Logistique Sarl vous informe.'),
        );
        $this->assertSame(
            'Douala Freight SA',
            ProcessDocumentOcr::extraireExpediteurOrganisation('Le groupe Douala Freight SA vous informe.'),
        );
    }

    public function test_la_simple_formule_de_politesse_nest_pas_confondue_avec_un_destinataire(): void
    {
        $this->assertNull(ProcessDocumentOcr::extraireDestinataire("Objet : Défis Actuels\n\nMonsieur,\n\nÀ l'heure de la quête de performance..."));
        $this->assertNull(ProcessDocumentOcr::extraireDestinataire('Lettre sans mention explicite de son destinataire.'));
        $this->assertNull(ProcessDocumentOcr::extraireDestinataire(null));
        $this->assertNull(ProcessDocumentOcr::extraireDestinataire(''));
    }

    public function test_lorganisation_expeditrice_est_extraite_de_la_mention_expediteur(): void
    {
        $this->assertSame(
            'ABC Assurances Sarl',
            ProcessDocumentOcr::extraireExpediteurOrganisation("Expéditeur : ABC Assurances Sarl\n\nObjet : Sinistre"),
        );
    }

    public function test_lorganisation_expeditrice_est_extraite_de_la_mention_raison_sociale(): void
    {
        // Vérifie que « Raison sociale » est reconnue comme un marqueur fiable.
        $this->assertSame(
            'The Best Group (TBG)',
            ProcessDocumentOcr::extraireExpediteurOrganisation("Raison sociale : The Best Group (TBG)\nRégime d'imposition : Réel"),
        );
    }

    public function test_lorganisation_expeditrice_est_extraite_dune_forme_juridique_courante(): void
    {
        $this->assertSame(
            'ITSC Sarl',
            ProcessDocumentOcr::extraireExpediteurOrganisation('ITSC Sarl Cybersécurité — Pentesting, Analyse de risque réseau - Audit.'),
        );
        $this->assertSame(
            'Cabinet Ndiaye',
            ProcessDocumentOcr::extraireExpediteurOrganisation('Le Cabinet Ndiaye vous informe que...'),
        );
    }

    public function test_un_fragment_ocr_isole_sur_sa_propre_ligne_nest_pas_recolle_au_nom_de_lorganisation(): void
    {
        // Vérifie qu'un fragment de bruit sur sa ligne n'est pas recollé au nom suivant.
        $this->assertSame(
            'ITSC Sarl',
            ProcessDocumentOcr::extraireExpediteurOrganisation("URITE\nITSC Sarl cyeiRi en Pen testing Anatyse\n\nMardi le 21 Juillet 2026"),
        );
    }

    public function test_un_courrier_sans_forme_juridique_ne_propose_aucune_organisation(): void
    {
        // Vérifie qu'un assuré sans forme juridique ne donne aucune proposition.
        $this->assertNull(ProcessDocumentOcr::extraireExpediteurOrganisation('Je soussigné Jean Dupont, déclare avoir été victime...'));
        $this->assertNull(ProcessDocumentOcr::extraireExpediteurOrganisation(null));
        $this->assertNull(ProcessDocumentOcr::extraireExpediteurOrganisation(''));
    }

    public function test_le_suffixe_sa_avec_points_est_reconnu(): void
    {
        // Vérifie que « S.A. » est reconnu malgré le point final.
        $this->assertSame(
            'ABC Assurances S.A.',
            ProcessDocumentOcr::extraireExpediteurOrganisation('Police souscrite auprès de la compagnie ABC Assurances S.A. le 2 janvier.'),
        );
    }

    public function test_une_mention_de_nsia_elle_meme_nest_jamais_proposee_comme_expediteur(): void
    {
        // Vérifie qu'on écarte NSIA, mentionnée dans la plupart des réclamations.
        $this->assertNull(ProcessDocumentOcr::extraireExpediteurOrganisation(
            "Ce bien est assuré auprès de NSIA Assurances SA depuis janvier 2024.\nMonsieur EYENGA Paul",
        ));
    }

    public function test_un_vrai_tiers_est_trouve_meme_apres_une_mention_de_nsia(): void
    {
        // Vérifie qu'on retient la première correspondance qui n'est pas NSIA.
        $this->assertSame(
            'Garage Excellence Auto Sarl',
            ProcessDocumentOcr::extraireExpediteurOrganisation(
                'Ce bien est assuré auprès de NSIA Assurances SA depuis janvier 2024. '
                .'Le véhicule a été réparé par Garage Excellence Auto Sarl.',
            ),
        );
    }

    public function test_les_connecteurs_minuscules_ne_tronquent_plus_le_nom_de_lorganisation(): void
    {
        // Vérifie que le nom complet est capturé malgré les connecteurs.
        $this->assertSame(
            "Cabinet d'Expertise Immobilière du Centre Sarl",
            ProcessDocumentOcr::extraireExpediteurOrganisation("L'Expert,\nCabinet d'Expertise Immobilière du Centre Sarl"),
        );
    }

    public function test_cabinet_davocats_est_reconnu_malgre_lelision(): void
    {
        // Vérifie que « Cabinet d'Avocats » est reconnu.
        $this->assertSame(
            'Cabinet d\'Avocats NKOTO',
            ProcessDocumentOcr::extraireExpediteurOrganisation("Cabinet d'Avocats NKOTO & Associés\nAvocats au Barreau du Cameroun"),
        );
    }

    public function test_les_formes_juridiques_anglophones_sont_reconnues(): void
    {
        // Vérifie les formes juridiques anglophones comme PLC et Ltd.
        $this->assertSame(
            'Golden Motors Cameroon PLC',
            ProcessDocumentOcr::extraireExpediteurOrganisation("Golden Motors Cameroon PLC\nP.O. Box 331 Buea, South West Region"),
        );
        $this->assertSame(
            'CamTrans Logistics Ltd',
            ProcessDocumentOcr::extraireExpediteurOrganisation('Fourni par CamTrans Logistics Ltd le 5 mars.'),
        );
        $this->assertSame(
            'Douala Freight Co. Ltd',
            ProcessDocumentOcr::extraireExpediteurOrganisation('Livré par Douala Freight Co. Ltd la semaine dernière.'),
        );
    }

    public function test_une_organisation_sans_forme_juridique_est_proposee_pres_dun_bloc_de_coordonnees(): void
    {
        // Vérifie le dernier repli, près d'un bloc de coordonnées, sur des lignes en majuscules.
        $this->assertSame(
            'TRANSCAM VOYAGES',
            ProcessDocumentOcr::extraireExpediteurOrganisation("TRANSCAM VOYAGES\nBP 4521 Douala - Tél: 233 42 10 12"),
        );
        $this->assertSame(
            'GARAGE DÉPANNAGE EXPRESS',
            ProcessDocumentOcr::extraireExpediteurOrganisation("GARAGE DÉPANNAGE EXPRESS\nBP 900 Yaoundé - Tél: 699001122"),
        );
    }

    public function test_une_ligne_en_casse_normale_contenant_juste_le_mot_sarl_nest_plus_renvoyee_en_entier(): void
    {
        // Vérifie qu'une ligne en casse normale ne renvoie pas la ligne entière, mieux vaut ne rien proposer.
        $this->assertNull(ProcessDocumentOcr::extraireExpediteurOrganisation(
            "oft SARL, À l'attention de Monsieur le Directeur Général\nTel: 696458382/673925399",
        ));
    }

    public function test_le_nom_est_repere_meme_a_plusieurs_lignes_du_marqueur(): void
    {
        // Vérifie que la fenêtre de trois lignes retrouve un nom séparé du marqueur.
        $this->assertSame(
            'CAMEROON LOGISTICS EXPRESS',
            ProcessDocumentOcr::extraireExpediteurOrganisation(
                "CAMEROON LOGISTICS EXPRESS\nVotre partenaire transport et logistique\nZone Industrielle Bassa\nRC/YAO/2015/B/2201",
            ),
        );
    }

    public function test_le_marqueur_rc_fonctionne_sans_le_symbole_n_degre(): void
    {
        // Vérifie que « RC » sans « N° » devant est reconnu.
        $this->assertSame(
            'GARAGE MODERNE',
            ProcessDocumentOcr::extraireExpediteurOrganisation("GARAGE MODERNE\nRC/YAO/2010/B/1500"),
        );
    }

    public function test_le_marqueur_niu_fonctionne_avec_des_points_entre_les_lettres(): void
    {
        // Vérifie que « N.I.U. » avec points est reconnu.
        $this->assertSame(
            'COMPTOIR GENERAL DU CENTRE',
            ProcessDocumentOcr::extraireExpediteurOrganisation("COMPTOIR GENERAL DU CENTRE\nN.I.U. : M012345678T"),
        );
    }

    public function test_le_nom_pres_de_la_direction_generale_est_propose(): void
    {
        $this->assertSame(
            'GROUPEMENT DES TRANSPORTEURS DU CENTRE',
            ProcessDocumentOcr::extraireExpediteurOrganisation("Bien à vous,\n\nLa Direction Générale\nGROUPEMENT DES TRANSPORTEURS DU CENTRE"),
        );
    }

    public function test_lorganisation_est_extraite_dune_formule_dautopresentation(): void
    {
        // Vérifie la formule d'auto-présentation du corps du texte, quand l'en-tête est illisible.
        $this->assertSame(
            'TransCam Logistique',
            ProcessDocumentOcr::extraireExpediteurOrganisation('La société TransCam Logistique propose ses services depuis 2010.'),
        );
        $this->assertSame(
            'Bati Plus',
            ProcessDocumentOcr::extraireExpediteurOrganisation("L'entreprise Bati Plus vous remercie de votre confiance."),
        );
        $this->assertSame(
            'Douala Freight',
            ProcessDocumentOcr::extraireExpediteurOrganisation('Le groupe Douala Freight est heureux de vous compter parmi ses clients.'),
        );
        $this->assertSame(
            'Air Cameroun',
            ProcessDocumentOcr::extraireExpediteurOrganisation('La compagnie Air Cameroun dessert cette ligne.'),
        );
    }

    public function test_lorganisation_est_extraite_dune_formule_dautopresentation_a_la_premiere_personne(): void
    {
        // Vérifie la variante à la première personne, « Notre firme ».
        $this->assertSame(
            'The Best Group',
            ProcessDocumentOcr::extraireExpediteurOrganisation('Notre firme The Best Group est spécialisée dans l\'Ingénierie Informatique.'),
        );
        $this->assertSame(
            'Bati Plus',
            ProcessDocumentOcr::extraireExpediteurOrganisation('Notre société Bati Plus vous remercie de votre confiance.'),
        );
    }

    public function test_lorganisation_est_extraite_du_vrai_texte_ocr_degrade_du_document_formavision(): void
    {
        // Retrouve l'organisation par l'auto-présentation quand l'en-tête est illisible.
        $extraitReel = "RMA N.COM *\nn GADGXII'SSI!IPGH-TEŒ\n\nSis Carrefour Camp\n\nSonel Essos\n1 34 /656 54 11 56\n\n"
            ."Tel : 222 20 09 11/670 915\nRC/YAO/2007/B/4014 NLU. : P037200023062T\n"
            ."Nous vous prions d'accorder une attention particulière à l'étude de notre offre.\n"
            .'La société FORMAVISION Cameroun créée en 2007 est une filiale du groupe FORMAVISION International.';

        $this->assertSame('FORMAVISION Cameroun', ProcessDocumentOcr::extraireExpediteurOrganisation($extraitReel));
    }

    public function test_lauto_presentation_ne_confond_pas_nsia_ni_un_tiers_cite(): void
    {
        // Applique le même filtre NSIA que les autres motifs.
        $this->assertNull(ProcessDocumentOcr::extraireExpediteurOrganisation('Je suis assuré auprès de la société NSIA Assurances depuis 2020.'));

        // Accepte le même risque de tiers cité que pour les autres motifs.
        $this->assertSame(
            'Garage Excellence',
            ProcessDocumentOcr::extraireExpediteurOrganisation(
                "Le véhicule a été pris en charge par la société Garage Excellence, qui a établi un devis.\nMonsieur EYENGA Paul",
            ),
        );
    }

    public function test_un_assure_qui_donne_son_numero_personnel_nest_jamais_confondu_avec_une_organisation(): void
    {
        // Vérifie qu'une signature d'assuré en casse normale n'est pas proposée comme organisation.
        $this->assertNull(ProcessDocumentOcr::extraireExpediteurOrganisation("Je vous prie de me contacter au besoin.\nJean Dupont\nTél : 6 77 88 99 00"));
        $this->assertNull(ProcessDocumentOcr::extraireExpediteurOrganisation("Cordialement,\nMonsieur EYENGA Paul\nTél: 677889900"));
    }

    // Vérifie le dernier recours : le nom de domaine de l'e-mail comme organisation.
    public function test_lorganisation_est_proposee_depuis_le_domaine_dun_email_en_dernier_recours(): void
    {
        $this->assertSame(
            'Easytechgroup',
            ProcessDocumentOcr::extraireExpediteurOrganisation(
                "Bonjour,\nJe vous contacte au sujet de notre dossier.\nCordialement,\nKamga Pamela\nkpamela@easytechgroup.net",
            ),
        );

        // Garde la priorité à un motif plus fiable, comme la forme juridique.
        $this->assertSame(
            'ITSC Sarl',
            ProcessDocumentOcr::extraireExpediteurOrganisation('ITSC Sarl vous informe. Contact : compta@itsc-sarl.cm'),
        );

        // Ne propose jamais un fournisseur d'e-mail public.
        $this->assertNull(ProcessDocumentOcr::extraireExpediteurOrganisation(
            'Merci de me répondre à john@gmail.com dès que possible.',
        ));
        $this->assertNull(ProcessDocumentOcr::extraireExpediteurOrganisation(
            'Contact : service.client@yahoo.fr',
        ));

        // Écarte aussi le domaine de NSIA, avec le même filtre.
        $this->assertNull(ProcessDocumentOcr::extraireExpediteurOrganisation(
            'Message envoyé depuis agent@nsia-assurances.cm, sans autre repère.',
        ));
    }

    public function test_le_telephone_et_ladresse_de_lexpediteur_sont_extraits_de_la_mention_contacts(): void
    {
        // Vérifie que le téléphone s'arrête avant « BP » et qu'un seul numéro est gardé.
        $texte = "N° RC/YAO/2019/B/433 - Contribuable : M051912784615T - NIU : M051912784615T\nContacts : (00237)658239075/ 675179454 BP 2138 Yaoundé Cameroun - Mail:";

        $this->assertSame('(00237)658239075', ProcessDocumentOcr::extraireExpediteurTelephone($texte));
        $this->assertSame('BP 2138 Yaoundé Cameroun', ProcessDocumentOcr::extraireExpediteurAdresse($texte));
        $this->assertNull(ProcessDocumentOcr::extraireExpediteurEmail($texte));
    }

    public function test_ladresse_tolere_une_virgule_entre_bp_et_le_numero(): void
    {
        // Vérifie qu'une virgule entre « BP » et le numéro est acceptée.
        $this->assertSame(
            'BP, 4568 Yaoundé Cameroun',
            ProcessDocumentOcr::extraireExpediteurAdresse('Contactez-nous : BP, 4568 Yaoundé Cameroun'),
        );
    }

    public function test_le_telephone_est_extrait_de_la_mention_tel(): void
    {
        $this->assertSame(
            '677889900',
            ProcessDocumentOcr::extraireExpediteurTelephone("Cordialement,\nJean Dupont\nTél: 677889900"),
        );
    }

    public function test_le_telephone_est_extrait_sans_marqueur_via_un_indicatif_africain(): void
    {
        // Vérifie qu'un numéro précédé d'un indicatif africain est reconnu sans marqueur.
        $this->assertSame(
            '+237 694 006 485',
            ProcessDocumentOcr::extraireExpediteurTelephone("info@thebest-group.com\n+237 694 006 485\n\nHQ, Douala Cameroun"),
        );

        // Vérifie qu'un autre pays africain, comme le Ghana, est reconnu.
        $this->assertSame(
            '+233 24 123 4567',
            ProcessDocumentOcr::extraireExpediteurTelephone('Nous sommes joignables au +233 24 123 4567 pour toute question.'),
        );

        // Vérifie qu'un indicatif hors d'Afrique n'est pas reconnu.
        $this->assertNull(ProcessDocumentOcr::extraireExpediteurTelephone('Appelez le +33 6 12 34 56 78 pour toute question.'));

        // Écarte un numéro nu, sans « + » ni marqueur.
        $this->assertNull(ProcessDocumentOcr::extraireExpediteurTelephone('Référence dossier 2379481234, voir pièce jointe.'));
    }

    public function test_lemail_est_extrait_sans_marqueur_explicite(): void
    {
        // Vérifie que l'e-mail est reconnu sans marqueur, d'après son format.
        $this->assertSame(
            'info@thebest-group.com',
            ProcessDocumentOcr::extraireExpediteurEmail('info@thebest-group.com'),
        );
        $this->assertNull(ProcessDocumentOcr::extraireExpediteurEmail('Aucune adresse email dans ce texte.'));
    }

    public function test_sans_mention_de_contact_les_champs_telephone_email_adresse_restent_vides(): void
    {
        $this->assertNull(ProcessDocumentOcr::extraireExpediteurTelephone('Je soussigné Jean Dupont, déclare avoir été victime...'));
        $this->assertNull(ProcessDocumentOcr::extraireExpediteurTelephone(null));
        $this->assertNull(ProcessDocumentOcr::extraireExpediteurTelephone(''));
        $this->assertNull(ProcessDocumentOcr::extraireExpediteurAdresse('Je soussigné Jean Dupont, déclare avoir été victime...'));
        $this->assertNull(ProcessDocumentOcr::extraireExpediteurAdresse(null));
        $this->assertNull(ProcessDocumentOcr::extraireExpediteurAdresse(''));
        $this->assertNull(ProcessDocumentOcr::extraireExpediteurEmail(null));
        $this->assertNull(ProcessDocumentOcr::extraireExpediteurEmail(''));
    }

    public function test_le_rc_est_extrait_du_vrai_document_itsc_sarl(): void
    {
        // Vérifie le cas demandé.
        $this->assertSame(
            'RC/YAO/2019/B/433',
            ProcessDocumentOcr::extraireExpediteurRc(
                'N° RC/YAO/2019/B/433 - Contribuable : M051912784615T - NIU : M051912784615T',
            ),
        );
    }

    public function test_le_rc_est_extrait_quand_n_degre_suit_rc_au_lieu_de_le_preceder(): void
    {
        // Vérifie « RC N° » avec le numéro après « RC ».
        $this->assertSame(
            'RC N° : CM-DLA-02-2025-B-00827',
            ProcessDocumentOcr::extraireExpediteurRc('Sté au Capital de 990 000 FCFA RC N° : CM-DLA-02-2025-B-00827'),
        );
    }

    public function test_le_rc_ne_colle_pas_le_mot_suivant_sans_espace(): void
    {
        // Vérifie que le numéro RC s'arrête au dernier chiffre, sans avaler le mot collé.
        $this->assertSame(
            'RC/DLA/2020/B/3204',
            ProcessDocumentOcr::extraireExpediteurRc(
                "EASYTECH GROUP S.A avec CA Capital social 50 000 000 FCFA, RCCM N°\nRC/DLA/2020/B/3204Contr. N° M062015196381P",
            ),
        );
    }

    public function test_sans_mention_rc_le_champ_reste_vide(): void
    {
        $this->assertNull(ProcessDocumentOcr::extraireExpediteurRc('Je soussigné Jean Dupont, déclare avoir été victime...'));
        $this->assertNull(ProcessDocumentOcr::extraireExpediteurRc(null));
        $this->assertNull(ProcessDocumentOcr::extraireExpediteurRc(''));
    }

    public function test_le_niu_est_extrait_de_la_mention_niu_ou_contribuable(): void
    {
        $this->assertSame(
            'M051912784615T',
            ProcessDocumentOcr::extraireExpediteurNiu(
                'N° RC/YAO/2019/B/433 - Contribuable : M051912784615T - NIU : M051912784615T',
            ),
        );
        $this->assertSame('P012345678A', ProcessDocumentOcr::extraireExpediteurNiu('Contribuable : P012345678A'));
    }

    public function test_le_niu_tolere_la_confusion_ocr_i_l_sur_le_vrai_document_formavision(): void
    {
        // Tolère la confusion entre « I » et « L » dans le sigle, sans corriger l'OCR en général.
        $this->assertSame('P037200023062T', ProcessDocumentOcr::extraireExpediteurNiu(
            'RC/YAO/2007/B/4014 NLU. : P037200023062T',
        ));
        $this->assertSame('P037200023062T', ProcessDocumentOcr::extraireExpediteurNiu(
            'N.U.L: P037200023062T',
        ));
    }

    public function test_le_niu_est_extrait_sans_label_quand_il_est_juste_a_cote_du_rc(): void
    {
        // Vérifie le NIU sans étiquette, commençant par P ou M, à côté du RC.
        $this->assertSame(
            'M021912751106K',
            ProcessDocumentOcr::extraireExpediteurNiu("GARAGE MODERNE\nRC/DLA/2019/B/942 | M021912751106K"),
        );

        // Vérifie le cas sans séparateur et avec le préfixe « P ».
        $this->assertSame(
            'P123456789012K',
            ProcessDocumentOcr::extraireExpediteurNiu('RC/DLA/2019/B/942 P123456789012K'),
        );

        // Vérifie qu'un mot ordinaire après le RC n'est jamais pris pour un NIU.
        $this->assertNull(
            ProcessDocumentOcr::extraireExpediteurNiu('RC/YAO/2019/B/433 Monsieur Jean vous informe...'),
        );

        // Vérifie qu'un RC seul n'invente pas de NIU.
        $this->assertNull(
            ProcessDocumentOcr::extraireExpediteurNiu("GARAGE MODERNE\nRC/YAO/2010/B/1500"),
        );
    }

    public function test_le_niu_est_extrait_quand_etiquete_n_degre_au_lieu_de_niu(): void
    {
        // Vérifie « N° » comme étiquette, à condition d'une forme de NIU.
        $this->assertSame(
            'P012345678A',
            ProcessDocumentOcr::extraireExpediteurNiu('N° : P012345678A'),
        );
        $this->assertSame(
            'M051912784615T',
            ProcessDocumentOcr::extraireExpediteurNiu('N° M051912784615T'),
        );

        // Vérifie qu'un « N° » suivi d'un RC n'est pas pris pour un NIU.
        $this->assertNull(
            ProcessDocumentOcr::extraireExpediteurNiu('N° RC/YAO/2019/B/433'),
        );
    }

    public function test_le_niu_est_extrait_quand_etiquete_cont_n_degre(): void
    {
        // Vérifie l'abréviation « Contr. N° » de « Contribuable ».
        $this->assertSame(
            'M062015196381P',
            ProcessDocumentOcr::extraireExpediteurNiu(
                "EASYTECH GROUP S.A avec CA Capital social 50 000 000 FCFA, RCCM N°\nRC/DLA/2020/B/3204Contr. N° M062015196381P",
            ),
        );

        // Tolère l'abréviation sans « r » et en majuscules.
        $this->assertSame('P012345678A', ProcessDocumentOcr::extraireExpediteurNiu('Cont. N° : P012345678A'));
        $this->assertSame('M051912784615T', ProcessDocumentOcr::extraireExpediteurNiu('CONTR N° M051912784615T'));
    }

    public function test_le_niu_est_extrait_quand_etiquete_n_degre_cont_dans_lordre_inverse(): void
    {
        // Vérifie l'ordre inversé « N° cont. ».
        $this->assertSame(
            'MOQ71812712493',
            ProcessDocumentOcr::extraireExpediteurNiu('RC/DLA/2018/B/2407 N° cont. MOQ71812712493'),
        );
        $this->assertSame('P012345678A', ProcessDocumentOcr::extraireExpediteurNiu('N° Cont. : P012345678A'));
        $this->assertSame('M051912784615T', ProcessDocumentOcr::extraireExpediteurNiu('N° CONTR M051912784615T'));
    }

    public function test_sans_mention_niu_le_champ_reste_vide(): void
    {
        $this->assertNull(ProcessDocumentOcr::extraireExpediteurNiu('Je soussigné Jean Dupont, déclare avoir été victime...'));
        $this->assertNull(ProcessDocumentOcr::extraireExpediteurNiu(null));
        $this->assertNull(ProcessDocumentOcr::extraireExpediteurNiu(''));
    }

    public function test_le_nom_de_lexpediteur_est_extrait_de_je_soussigne(): void
    {
        // Vérifie « Je soussigné(e) », convention administrative où un déclarant s'identifie.
        $this->assertSame('Jean Dupont', ProcessDocumentOcr::extraireExpediteurNom('Je soussigné Jean Dupont, déclare avoir été victime...'));
        $this->assertSame('Marie Curie', ProcessDocumentOcr::extraireExpediteurNom('Je soussignée Marie Curie, née le...'));
        $this->assertSame('Paul Biya', ProcessDocumentOcr::extraireExpediteurNom('Je soussigné, Monsieur Paul Biya, demeurant...'));
    }

    public function test_le_nom_de_lexpediteur_est_extrait_dun_marqueur_de_signature(): void
    {
        $this->assertSame('Jean Dupont', ProcessDocumentOcr::extraireExpediteurNom("Cordialement,\n\nSigné : Jean Dupont"));
        $this->assertSame('Marie Curie', ProcessDocumentOcr::extraireExpediteurNom("Bien à vous,\nSignature : Marie Curie"));
    }

    public function test_une_simple_civilite_en_signature_ne_propose_pas_de_nom(): void
    {
        // Écarte une simple civilité en signature, hors périmètre.
        $this->assertNull(ProcessDocumentOcr::extraireExpediteurNom("Cordialement,\nMonsieur EYENGA Paul\nTél: 677889900"));
        $this->assertNull(ProcessDocumentOcr::extraireExpediteurNom(null));
        $this->assertNull(ProcessDocumentOcr::extraireExpediteurNom(''));
    }

    public function test_le_mode_de_reception_email_est_detecte_via_len_tete_de(): void
    {
        // Vérifie qu'un en-tête « De : » suivi d'une adresse est un signal spécifique.
        $this->assertSame('email', ProcessDocumentOcr::extraireModeReception("De : jean.dupont@gmail.com\nEnvoyé : lundi 3 mars\nObjet : Réclamation"));
        $this->assertSame('email', ProcessDocumentOcr::extraireModeReception('From: paul@example.cm'));
    }

    public function test_une_simple_adresse_mail_en_signature_ne_suffit_pas_pour_le_mode_de_reception(): void
    {
        $this->assertNull(ProcessDocumentOcr::extraireModeReception("Cordialement,\nJean Dupont\nEmail: jean@gmail.com"));
    }

    public function test_le_mode_de_reception_fax_est_detecte_via_le_bandeau_de_telecopie(): void
    {
        $this->assertSame('fax', ProcessDocumentOcr::extraireModeReception('04/09/2026 14:32 FAX +237 6XX XX XX XX P.001/003'));
        $this->assertSame('fax', ProcessDocumentOcr::extraireModeReception('TELECOPIE Page 1/2'));
    }

    public function test_un_simple_numero_de_fax_en_en_tete_ne_suffit_pas_pour_le_mode_de_reception(): void
    {
        // Vérifie qu'un « Tél/Fax » d'en-tête n'est qu'un moyen de contact.
        $this->assertNull(ProcessDocumentOcr::extraireModeReception("ITSC Sarl\nTél/Fax : 222 20 09 11"));
        $this->assertNull(ProcessDocumentOcr::extraireModeReception("Yaoundé, le 07 Janvier 2026\n\nMonsieur le Directeur Général,"));
        $this->assertNull(ProcessDocumentOcr::extraireModeReception(null));
        $this->assertNull(ProcessDocumentOcr::extraireModeReception(''));
    }

    public function test_une_administration_sans_bloc_de_coordonnees_ni_forme_juridique_reste_une_limite_assumee(): void
    {
        // Documente la limite : une administration sans coordonnées ni forme juridique n'est pas détectée.
        $this->assertNull(ProcessDocumentOcr::extraireExpediteurOrganisation(
            "RÉPUBLIQUE DU CAMEROUN\nMINISTÈRE DES FINANCES\n\nMonsieur Le Directeur Général,\nconformément aux dispositions du Code CIMA.",
        ));
    }

    public function test_une_sortie_vide_de_tesseract_est_une_absence_de_texte_pas_une_panne(): void
    {
        $sortieVide = new RuntimeException("Error! The command did not produce any output.\n\nReturned message:\n\nEstimating resolution as 316");
        $pdfNonLisible = new RuntimeException("Error! The command did not produce any output.\n\nError in pixReadStream: Pdf reading is not supported\nError during processing.");
        $binaireAbsent = new RuntimeException('tesseract not found');

        $this->assertTrue(ProcessDocumentOcr::estUneAbsenceDeTexte($sortieVide));
        $this->assertFalse(ProcessDocumentOcr::estUneAbsenceDeTexte($pdfNonLisible));
        $this->assertFalse(ProcessDocumentOcr::estUneAbsenceDeTexte($binaireAbsent));
    }

    public function test_une_configuration_tessdata_incomplete_est_une_panne_expliquee(): void
    {
        // Vérifie qu'un fichier de configuration manquant est une panne, pas un scan sans texte.
        $configManquante = new RuntimeException("Error! The command did not produce any output.\n\nReturned message:\n\nread_params_file: Can't open tsv\nEstimating resolution as 316");

        $this->assertFalse(ProcessDocumentOcr::estUneAbsenceDeTexte($configManquante));
        $this->assertStringContainsString('configs/', ProcessDocumentOcr::messageLisible($configManquante));
        $this->assertStringContainsString('pas en cause', ProcessDocumentOcr::messageLisible($configManquante));
    }

    public function test_un_echec_definitif_marque_le_courrier_trace_un_message_lisible_et_notifie(): void
    {
        Event::fake([OcrTermine::class]);

        $courrier = $this->courrierScanne();

        (new ProcessDocumentOcr($courrier))->failed(
            new RuntimeException("Error! The command did not produce any output.\nError in pixReadStream: Pdf reading is not supported")
        );

        $this->assertSame('echec', $courrier->refresh()->ocr_statut);

        $entree = CourrierHistorique::where('courrier_id', $courrier->id)->where('action', 'ocr_echec')->firstOrFail();

        $this->assertStringContainsString('Ghostscript', $entree->commentaire);
        $this->assertStringNotContainsString('pixReadStream', $entree->commentaire);

        Event::assertDispatched(OcrTermine::class, fn (OcrTermine $e) => $e->courrierId === $courrier->id && $e->statut === 'echec');
    }

    public function test_un_echec_inconnu_recoit_un_message_generique(): void
    {
        $courrier = $this->courrierScanne();

        (new ProcessDocumentOcr($courrier))->failed(new RuntimeException('Segmentation fault'));

        $entree = CourrierHistorique::where('courrier_id', $courrier->id)->where('action', 'ocr_echec')->firstOrFail();

        $this->assertStringContainsString('relancer la numérisation', $entree->commentaire);
        $this->assertStringNotContainsString('Segmentation', $entree->commentaire);
    }
}
