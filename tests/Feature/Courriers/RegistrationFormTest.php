<?php

namespace Tests\Feature\Courriers;

use App\Jobs\IndexCourrierJob;
use App\Jobs\ProcessBrouillonOcr;
use App\Jobs\ReplicateFichierJob;
use App\Livewire\Backend\RegistrationForm;
use App\Models\Courrier;
use App\Models\CourrierBrouillon;
use App\Models\CourrierHistorique;
use App\Models\OrganizationUnit;
use App\Models\Privilege;
use App\Models\Profil;
use App\Models\RegleClassement;
use App\Models\Service;
use App\Models\TransfertService;
use App\Models\User;
use App\Notifications\CourrierNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class RegistrationFormTest extends TestCase
{
    use RefreshDatabase;

    private function utilisateurAvecProfil(string $nomProfil): User
    {
        $profil = Profil::firstOrCreate(['nom' => $nomProfil]);

        return User::factory()->create(['profil_id' => $profil->id]);
    }

    // Vérifie que le type de document est une liste déroulante, avec un champ libre pour « Autre ».

    public function test_choisir_autre_dans_la_liste_bascule_vers_un_champ_libre(): void
    {
        $agent = $this->utilisateurAvecProfil('Agent');
        $this->actingAs($agent);

        Livewire::test(RegistrationForm::class)
            ->assertSet('typeDocumentPersonnalise', false)
            ->set('form.type_document', '__autre__')
            ->assertSet('typeDocumentPersonnalise', true)
            ->assertSet('form.type_document', '');
    }

    public function test_un_type_de_document_personnalise_peut_etre_enregistre(): void
    {
        // Ne limite pas le type par une règle de validation, la liste ne restreignant que la saisie.
        $agent = $this->utilisateurAvecProfil('Agent');
        $service = Service::factory()->create(['code' => 'DIR']);
        $this->actingAs($agent);

        Livewire::test(RegistrationForm::class)
            ->set('form.sens', 'entrant')
            ->set('form.date_mouvement', now()->format('Y-m-d'))
            ->set('form.service_id', $service->id)
            ->set('form.objet', 'Cas particulier')
            ->set('form.type_document', '__autre__')
            ->set('form.type_document', 'Attestation de non-gage')
            ->set('form.mode_reception', 'email')
            ->set('form.priorite', 'normale')
            ->set('form.confidentialite', 1)
            ->call('enregistrer')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('courriers', ['type_document' => 'Attestation de non-gage']);
    }

    public function test_choisir_dans_la_liste_revient_depuis_le_champ_libre(): void
    {
        $agent = $this->utilisateurAvecProfil('Agent');
        $this->actingAs($agent);

        Livewire::test(RegistrationForm::class)
            ->set('form.type_document', '__autre__')
            ->set('form.type_document', 'Un cas particulier')
            ->call('choisirTypeDocumentDansLaListe')
            ->assertSet('typeDocumentPersonnalise', false)
            ->assertSet('form.type_document', '');
    }

    public function test_un_agent_peut_enregistrer_un_courrier(): void
    {
        $agent = $this->utilisateurAvecProfil('Agent');
        $service = Service::factory()->create(['code' => 'DIR']);

        $this->actingAs($agent);

        $response = Livewire::test(RegistrationForm::class)
            ->set('form.sens', 'entrant')
            ->set('form.date_mouvement', now()->format('Y-m-d'))
            ->set('form.service_id', $service->id)
            ->set('form.objet', 'Réclamation client')
            ->set('form.type_document', 'Réclamation')
            ->set('form.mode_reception', 'email')
            ->set('form.expediteur_nom', 'Jean Dupont')
            ->set('form.priorite', 'haute')
            ->set('form.confidentialite', 1)
            ->call('enregistrer');

        $response->assertHasNoErrors();

        $this->assertDatabaseCount('courriers', 1);

        $courrier = Courrier::firstOrFail();

        $this->assertMatchesRegularExpression(
            '/^GEC-'.now()->year.'-\d{6}$/',
            $courrier->numero_reference,
        );
        // Vérifie qu'une réclamation n'est pas un sinistre, donc attend le transfert par l'accueil.
        $this->assertSame('en_attente_de_transfert', $courrier->statut);
        // Ignore le service saisi pour un courrier entrant, choisi au transfert.
        $this->assertNull($courrier->service_id);

        $this->assertSame(1, CourrierHistorique::where('courrier_id', $courrier->id)
            ->where('action', 'creation')
            ->where('auteur_id', $agent->id)
            ->count());
    }

    // Vérifie qu'un sinistre est transféré et accepté d'office vers le service proposé par les règles.
    public function test_un_sinistre_est_transfere_automatiquement_au_service_propose(): void
    {
        Notification::fake();
        $agent = $this->utilisateurAvecProfil('Agent');
        $responsableDsin = $this->utilisateurAvecProfil('Responsable de service');
        $dsin = Service::factory()->create(['code' => 'DSIN', 'responsable_id' => $responsableDsin->id]);
        RegleClassement::factory()->create([
            'mots_cles' => ['sinistre'],
            'service_propose_id' => $dsin->id,
        ]);
        $this->actingAs($agent);

        Livewire::test(RegistrationForm::class)
            ->set('form.sens', 'entrant')
            ->set('form.date_mouvement', now()->format('Y-m-d'))
            ->set('form.objet', 'Déclaration de sinistre')
            ->set('form.type_document', 'Sinistre')
            ->set('form.mode_reception', 'email')
            ->set('form.priorite', 'normale')
            ->set('form.confidentialite', 1)
            ->call('enregistrer')
            ->assertHasNoErrors();

        $courrier = Courrier::firstOrFail();
        $this->assertSame('enregistre', $courrier->statut);
        $this->assertSame($dsin->id, $courrier->service_id);
        $this->assertSame(TransfertService::ACCEPTE, $courrier->dernierTransfert->statut);
        $this->assertNotNull($courrier->dernierTransfert->numero_decharge);
        $this->assertSame($agent->id, $courrier->dernierTransfert->transfere_par_id);
        $this->assertTrue(CourrierHistorique::where('courrier_id', $courrier->id)->where('action', 'transfert')->exists());
        Notification::assertSentTo($responsableDsin, CourrierNotification::class, fn ($n) => $n->action === 'transmission' && $n->envoyePar?->id === $agent->id);
    }

    // Vérifie qu'un sinistre sans service résolu reste à transférer, jamais orphelin.
    public function test_un_sinistre_sans_regle_de_classement_reste_a_transferer(): void
    {
        $agent = $this->utilisateurAvecProfil('Agent');
        $this->actingAs($agent);

        Livewire::test(RegistrationForm::class)
            ->set('form.sens', 'entrant')
            ->set('form.date_mouvement', now()->format('Y-m-d'))
            ->set('form.objet', 'Déclaration de sinistre')
            ->set('form.type_document', 'Sinistre')
            ->set('form.mode_reception', 'email')
            ->set('form.priorite', 'normale')
            ->set('form.confidentialite', 1)
            ->call('enregistrer')
            ->assertHasNoErrors();

        $courrier = Courrier::firstOrFail();
        $this->assertSame('en_attente_de_transfert', $courrier->statut);
        $this->assertNull($courrier->service_id);
    }

    // Vérifie qu'un service forgé n'est jamais gardé pour un courrier entrant.
    public function test_un_service_force_pour_un_entrant_est_ignore(): void
    {
        $agent = $this->utilisateurAvecProfil('Agent');
        $service = Service::factory()->create(['code' => 'DI']);
        $this->actingAs($agent);

        Livewire::test(RegistrationForm::class)
            ->set('form.sens', 'entrant')
            ->set('form.date_mouvement', now()->format('Y-m-d'))
            ->set('form.objet', 'Tentative de contournement')
            ->set('form.type_document', 'Lettre')
            ->set('form.mode_reception', 'email')
            ->set('form.priorite', 'normale')
            ->set('form.confidentialite', 1)
            ->set('form.service_id', $service->id)
            ->call('enregistrer')
            ->assertHasNoErrors();

        $courrier = Courrier::firstOrFail();
        $this->assertSame('en_attente_de_transfert', $courrier->statut);
        $this->assertNull($courrier->service_id);
    }

    // Vérifie que le sélecteur de service n'apparaît que pour un courrier sortant.
    public function test_le_selecteur_de_service_napparait_que_pour_un_sortant(): void
    {
        $this->actingAs($this->utilisateurAvecProfil('Agent'));

        // Vérifie seulement que le sélecteur n'est pas proposé à un entrant.
        Livewire::test(RegistrationForm::class)
            ->set('form.sens', 'entrant')
            ->assertDontSee('Le service sera choisi au moment du transfert')
            ->assertDontSee('wire:model.live="departementSelectionneId"', false);
    }

    public function test_un_courrier_sortant_non_sinistre_saute_la_validation_dga(): void
    {
        // Limite ce comportement à l'entrant, le sortant gardant son circuit.
        $agent = $this->utilisateurAvecProfil('Agent');
        $service = Service::factory()->create(['code' => 'DIR']);
        $this->actingAs($agent);

        Livewire::test(RegistrationForm::class)
            ->set('form.sens', 'sortant')
            ->set('form.date_mouvement', now()->format('Y-m-d'))
            ->set('form.service_id', $service->id)
            ->set('form.objet', 'Réponse à un client')
            ->set('form.type_document', 'Lettre')
            ->set('form.mode_reception', 'email')
            ->set('form.priorite', 'normale')
            ->set('form.confidentialite', 1)
            ->call('enregistrer')
            ->assertHasNoErrors();

        $this->assertSame('enregistre', $service->courriers()->firstOrFail()->statut);
    }

    // Demande du 2026-12-04 : plus de sous-type ; un sinistre s'enregistre sans lui.
    public function test_un_sinistre_s_enregistre_sans_sous_type(): void
    {
        $agent = $this->utilisateurAvecProfil('Agent');
        $service = Service::factory()->create(['code' => 'DIR']);
        $this->actingAs($agent);

        Livewire::test(RegistrationForm::class)
            ->set('form.sens', 'sortant')
            ->set('form.date_mouvement', now()->format('Y-m-d\TH:i'))
            ->set('form.service_id', $service->id)
            ->set('form.objet', 'Accident de la route')
            ->set('form.type_document', 'Sinistre')
            ->call('enregistrer')
            ->assertHasNoErrors()
            ->assertDontSee('Sous-type');

        $this->assertNull($service->courriers()->firstOrFail()->sous_type_sinistre);
    }

    // Demande du 2026-12-04 : la date de réception se saisit avec l'heure.
    public function test_la_date_de_reception_garde_l_heure(): void
    {
        $agent = $this->utilisateurAvecProfil('Agent');
        $service = Service::factory()->create(['code' => 'DIR']);
        $this->actingAs($agent);

        Livewire::test(RegistrationForm::class)
            ->assertSee('type="datetime-local"', false)
            ->set('form.sens', 'sortant')
            ->set('form.date_mouvement', '2026-12-03T14:35')
            ->set('form.service_id', $service->id)
            ->set('form.objet', 'Demande de devis')
            ->set('form.type_document', 'Lettre')
            ->call('enregistrer')
            ->assertHasNoErrors();

        $courrier = $service->courriers()->firstOrFail();
        $this->assertSame('2026-12-03 14:35', $courrier->date_mouvement->format('Y-m-d H:i'));
        $this->assertSame('03/12/2026 à 14:35', $courrier->dateReceptionAffichee());
        // Les délais partent toujours du début de la journée de réception.
        $this->assertSame('00:00', $courrier->date_limite->format('H:i'));
    }

    // Vérifie que la référence externe n'est demandée que pour un sinistre.
    public function test_la_reference_externe_est_enregistree_pour_un_sinistre(): void
    {
        $agent = $this->utilisateurAvecProfil('Agent');
        $service = Service::factory()->create(['code' => 'DIR']);
        $this->actingAs($agent);

        Livewire::test(RegistrationForm::class)
            ->set('form.sens', 'sortant')
            ->set('form.date_mouvement', now()->format('Y-m-d'))
            ->set('form.service_id', $service->id)
            ->set('form.objet', 'Accident de la route')
            ->set('form.type_document', 'Sinistre')
            ->set('referenceExterne', 'NSIA/DCO/DS/DNCF/.......07/26')
            ->call('enregistrer')
            ->assertHasNoErrors();

        $this->assertSame('NSIA/DCO/DS/DNCF/.......07/26', $service->courriers()->firstOrFail()->reference_externe);
    }

    // Vérifie qu'une référence laissée en mémoire n'est pas enregistrée hors sinistre.
    public function test_la_reference_externe_est_ignoree_hors_sinistre(): void
    {
        $agent = $this->utilisateurAvecProfil('Agent');
        $service = Service::factory()->create(['code' => 'DIR']);
        $this->actingAs($agent);

        Livewire::test(RegistrationForm::class)
            ->set('form.sens', 'sortant')
            ->set('form.date_mouvement', now()->format('Y-m-d'))
            ->set('form.service_id', $service->id)
            ->set('form.objet', 'Réponse à un client')
            ->set('form.type_document', 'Lettre')
            ->set('referenceExterne', 'Une valeur qui ne devrait jamais être enregistrée')
            ->call('enregistrer')
            ->assertHasNoErrors();

        $this->assertNull($service->courriers()->firstOrFail()->reference_externe);
    }

    public function test_une_piece_jointe_est_stockee_sur_le_disque_s3(): void
    {
        Storage::fake('s3');
        Queue::fake([ReplicateFichierJob::class]);

        $agent = $this->utilisateurAvecProfil('Agent');
        $service = Service::factory()->create(['code' => 'DIR']);

        $this->actingAs($agent);

        $response = Livewire::test(RegistrationForm::class)
            ->set('form.sens', 'sortant')
            ->set('form.date_mouvement', now()->format('Y-m-d'))
            ->set('form.service_id', $service->id)
            ->set('form.objet', 'Courrier avec pièce jointe')
            ->set('form.type_document', 'Lettre')
            ->set('nouvellesPiecesJointes', [UploadedFile::fake()->create('copie.pdf', 100, 'application/pdf')])
            ->call('enregistrer');

        $response->assertHasNoErrors();

        $courrier = $service->courriers()->firstOrFail();
        $pieceJointe = $courrier->piecesJointes()->firstOrFail();

        $this->assertSame('copie.pdf', $pieceJointe->nom_original);
        $this->assertStringStartsWith("courriers/{$this->anneeCourante()}/DIR/{$courrier->numero_reference}/", $pieceJointe->fichier_path);
        Storage::disk('s3')->assertExists($pieceJointe->fichier_path);

        $this->assertSame(1, CourrierHistorique::where('courrier_id', $courrier->id)
            ->where('action', 'ajout_piece_jointe')
            ->count());

        // Vérifie que la copie de secours part en arrière-plan.
        Queue::assertPushedOn('replication', ReplicateFichierJob::class, fn (ReplicateFichierJob $job) => $job->chemin === $pieceJointe->fichier_path);
    }

    public function test_lenregistrement_reussit_sans_piece_jointe(): void
    {
        Storage::fake('s3');

        $agent = $this->utilisateurAvecProfil('Agent');
        $service = Service::factory()->create(['code' => 'DIR']);

        $this->actingAs($agent);

        Livewire::test(RegistrationForm::class)
            ->set('form.sens', 'sortant')
            ->set('form.date_mouvement', now()->format('Y-m-d'))
            ->set('form.service_id', $service->id)
            ->set('form.objet', 'Courrier sans pièce jointe')
            ->set('form.type_document', 'Lettre')
            ->call('enregistrer')
            ->assertHasNoErrors();

        $this->assertSame(0, $service->courriers()->firstOrFail()->piecesJointes()->count());
    }

    // Vérifie que la cascade site, département résout un vrai service, sans service en dessous.
    public function test_la_cascade_site_departement_resout_le_service_id(): void
    {
        $agent = $this->utilisateurAvecProfil('Agent');
        $service = Service::factory()->create(['code' => 'DIR']);
        $site = OrganizationUnit::factory()->create(['type' => OrganizationUnit::TYPE_SITE]);
        $departement = OrganizationUnit::factory()->create([
            'type' => OrganizationUnit::TYPE_DEPARTMENT,
            'parent_id' => $site->id,
            'service_id' => $service->id,
        ]);

        $this->actingAs($agent);

        $response = Livewire::test(RegistrationForm::class)
            ->set('form.sens', 'sortant')
            ->set('form.date_mouvement', now()->format('Y-m-d'))
            ->set('siteSelectionneId', $site->id)
            ->set('departementSelectionneId', $departement->id)
            ->set('form.objet', 'Courrier de test')
            ->set('form.type_document', 'Lettre')
            ->call('enregistrer');

        $response->assertHasNoErrors();

        $this->assertDatabaseHas('courriers', ['service_id' => $service->id]);
    }

    // Vérifie que la cascade reste utilisable pour un sortant même sans site choisi.
    public function test_la_cascade_resout_le_service_id_via_un_departement_racine_sans_site(): void
    {
        $agent = $this->utilisateurAvecProfil('Agent');
        $service = Service::factory()->create(['code' => 'DSIN']);
        $departementRacine = OrganizationUnit::factory()->create([
            'type' => OrganizationUnit::TYPE_DEPARTMENT,
            'parent_id' => null,
            'service_id' => $service->id,
        ]);

        $this->actingAs($agent);

        $response = Livewire::test(RegistrationForm::class)
            ->set('form.sens', 'sortant')
            ->set('form.date_mouvement', now()->format('Y-m-d'))
            ->assertSet('siteSelectionneId', null)
            ->set('departementSelectionneId', $departementRacine->id)
            ->set('form.objet', 'Courrier de test')
            ->set('form.type_document', 'Lettre')
            ->call('enregistrer');

        $response->assertHasNoErrors();

        $this->assertDatabaseHas('courriers', ['service_id' => $service->id]);
    }

    public function test_lobjet_recoit_un_texte_generique_quand_le_courrier_devient_confidentiel(): void
    {
        // Vérifie qu'un objet générique est imposé dès que le courrier devient confidentiel.
        $agent = $this->utilisateurAvecProfil('Agent');
        $this->actingAs($agent);

        Livewire::test(RegistrationForm::class)
            ->assertSet('form.objet', '')
            ->set('form.confidentialite', 2)
            ->assertSet('form.objet', 'Correspondance confidentielle (non ouverte)')
            ->assertSee('l\'agent qui enregistre');
    }

    public function test_le_texte_generique_confidentiel_necrase_pas_un_objet_deja_saisi(): void
    {
        $agent = $this->utilisateurAvecProfil('Agent');
        $this->actingAs($agent);

        Livewire::test(RegistrationForm::class)
            ->set('form.objet', 'Réclamation sinistre auto')
            ->set('form.confidentialite', 3)
            ->assertSet('form.objet', 'Réclamation sinistre auto');
    }

    // Vérifie qu'un objet extrait par l'OCR n'est pas gardé après le passage en confidentiel.
    public function test_lobjet_extrait_par_ocr_est_ecrase_quand_le_courrier_devient_confidentiel(): void
    {
        $agent = $this->utilisateurAvecProfil('Agent');
        $brouillon = $this->brouillon($agent, [
            'texte_ocr' => "Objet : Réclamation sinistre auto véhicule immatriculé\n",
        ]);
        $this->actingAs($agent);

        Livewire::test(RegistrationForm::class, ['brouillonId' => $brouillon->id])
            ->assertSet('form.objet', 'Réclamation sinistre auto véhicule immatriculé')
            ->set('form.confidentialite', 2)
            ->assertSet('form.objet', 'Correspondance confidentielle (non ouverte)');
    }

    // Vérifie que l'objet modifié par l'agent avant la bascule n'est pas écrasé.
    public function test_un_objet_ocr_modifie_par_lagent_nest_pas_ecrase_en_confidentiel(): void
    {
        $agent = $this->utilisateurAvecProfil('Agent');
        $brouillon = $this->brouillon($agent, [
            'texte_ocr' => "Objet : Réclamation sinistre auto\n",
        ]);
        $this->actingAs($agent);

        Livewire::test(RegistrationForm::class, ['brouillonId' => $brouillon->id])
            ->set('form.objet', 'Objet corrigé par l\'agent')
            ->set('form.confidentialite', 2)
            ->assertSet('form.objet', 'Objet corrigé par l\'agent');
    }

    public function test_le_service_nest_pas_preselectionne_si_plusieurs_services_existent(): void
    {
        // Vérifie que le service n'est requis que pour un sortant.
        $agent = $this->utilisateurAvecProfil('Agent');
        Service::factory()->create(['code' => 'DIR']);
        Service::factory()->create(['code' => 'FIN']);

        $this->actingAs($agent);

        $response = Livewire::test(RegistrationForm::class)
            ->set('form.sens', 'sortant')
            ->set('form.date_mouvement', now()->format('Y-m-d'))
            ->set('form.objet', 'Courrier de test')
            ->set('form.type_document', 'Lettre')
            ->call('enregistrer');

        $response->assertHasErrors(['form.service_id' => 'required']);
    }

    // Vérifie qu'un entrant sans service n'est plus une erreur.
    public function test_labsence_de_service_nest_pas_une_erreur_pour_un_courrier_entrant(): void
    {
        $agent = $this->utilisateurAvecProfil('Agent');
        $this->actingAs($agent);

        Livewire::test(RegistrationForm::class)
            ->set('form.sens', 'entrant')
            ->set('form.date_mouvement', now()->format('Y-m-d'))
            ->set('form.objet', 'Courrier de test')
            ->set('form.type_document', 'Lettre')
            ->call('enregistrer')
            ->assertHasNoErrors();

        $this->assertDatabaseCount('courriers', 1);
    }

    public function test_un_collaborateur_ne_peut_pas_acceder_au_formulaire(): void
    {
        $collaborateur = $this->utilisateurAvecProfil('Collaborateur');

        $this->actingAs($collaborateur);

        Livewire::test(RegistrationForm::class)->assertForbidden();
    }

    // Vérifie que la séquence est partagée entre un sortant et un entrant, pas cloisonnée par service.
    public function test_les_numeros_de_reference_sont_sequentiels_par_annee(): void
    {
        $agent = $this->utilisateurAvecProfil('Agent');
        $service = Service::factory()->create(['code' => 'FIN']);

        $this->actingAs($agent);

        Livewire::test(RegistrationForm::class)
            ->set('form.sens', 'sortant')
            ->set('form.date_mouvement', now()->format('Y-m-d'))
            ->set('form.service_id', $service->id)
            ->set('form.objet', 'Courrier de test 1')
            ->set('form.type_document', 'Lettre')
            ->call('enregistrer');

        Livewire::test(RegistrationForm::class)
            ->set('form.sens', 'entrant')
            ->set('form.date_mouvement', now()->format('Y-m-d'))
            ->set('form.objet', 'Courrier de test 2')
            ->set('form.type_document', 'Lettre')
            ->call('enregistrer');

        $references = Courrier::orderBy('id')->pluck('numero_reference');

        $this->assertSame("GEC-{$this->anneeCourante()}-000001", $references[0]);
        $this->assertSame("GEC-{$this->anneeCourante()}-000002", $references[1]);
    }

    private function brouillon(User $agent, array $attributs = []): CourrierBrouillon
    {
        return CourrierBrouillon::create(array_merge([
            'fichier_path' => 'brouillons/uuid-test.pdf',
            'nom_original' => 'scan.pdf',
            'type_mime' => 'application/pdf',
            'taille' => 1000,
            'cree_par_id' => $agent->id,
            'ocr_statut' => 'reussi',
            'texte_ocr' => 'Texte reconnu sur le scan.',
            'ocr_confiance' => 88,
            'numero_tampon_detecte' => "NSIA ASSURANCES 21 JUIL '26 10:26:48-1789553",
        ], $attributs));
    }

    // Vérifie qu'aucun guillemet droit n'est dans le bloc d'aperçu, qui afficherait son code comme du texte.
    public function test_lattribut_xdata_du_panneau_apercu_ne_contient_aucun_guillemet_droit(): void
    {
        Storage::fake('s3');
        $agent = $this->utilisateurAvecProfil('Agent');
        Storage::disk('s3')->put('brouillons/uuid-test.pdf', 'contenu du scan');
        $brouillon = $this->brouillon($agent);
        $this->actingAs($agent);

        $html = Livewire::test(RegistrationForm::class, ['brouillonId' => $brouillon->id])->html();

        $ancrage = strpos($html, 'activerDeplacement');
        $this->assertNotFalse($ancrage, 'Le panneau "Aperçu du document" ne s\'est pas affiché.');

        $debut = strrpos(substr($html, 0, $ancrage), 'x-data="{');
        $finAttribut = strpos($html, '}"', $ancrage);
        $bloc = substr($html, $debut + strlen('x-data="'), $finAttribut - ($debut + strlen('x-data="')) + 1);

        $this->assertStringNotContainsString('"', $bloc, 'Un guillemet droit dans le bloc x-data casse l\'attribut HTML.');
    }

    public function test_un_brouillon_prerempli_la_date_et_est_finalise_a_lenregistrement(): void
    {
        Storage::fake('s3');
        Queue::fake([ReplicateFichierJob::class, IndexCourrierJob::class]);

        $agent = $this->utilisateurAvecProfil('Agent');
        $service = Service::factory()->create(['code' => 'DIR']);
        Storage::disk('s3')->put('brouillons/uuid-test.pdf', 'contenu du scan');
        $brouillon = $this->brouillon($agent);

        $this->actingAs($agent);

        $composant = Livewire::test(RegistrationForm::class, ['brouillonId' => $brouillon->id])
            ->assertSet('form.date_mouvement', fn ($v) => str_starts_with($v, '2026-07-21'.'T')) // Pré-rempli depuis le tampon.
            ->assertSee('scan.pdf')
            ->set('form.sens', 'sortant')
            ->set('form.service_id', $service->id)
            ->set('form.objet', 'Courrier scanné')
            ->set('form.type_document', 'Lettre')
            ->call('enregistrer')
            ->assertHasNoErrors();

        $courrier = $service->courriers()->firstOrFail();

        $this->assertStringStartsWith("courriers/{$this->anneeCourante()}/DIR/{$courrier->numero_reference}.", $courrier->fichier_path);
        Storage::disk('s3')->assertExists($courrier->fichier_path);
        Storage::disk('s3')->assertMissing('brouillons/uuid-test.pdf');
        $this->assertSame('Texte reconnu sur le scan.', $courrier->texte_ocr);
        $this->assertSame('reussi', $courrier->ocr_statut);
        $this->assertSame(88, $courrier->ocr_confiance);
        $this->assertSame("NSIA ASSURANCES 21 JUIL '26 10:26:48-1789553", $courrier->numero_tampon_detecte);

        $this->assertDatabaseCount('courrier_brouillons', 0);

        // Vérifie que la finalisation d'un brouillon écrit une entrée d'historique.
        $this->assertDatabaseHas('courrier_historiques', [
            'courrier_id' => $courrier->id,
            'auteur_id' => $agent->id,
            'action' => 'numerisation',
        ]);

        Queue::assertPushedOn('replication', ReplicateFichierJob::class, fn (ReplicateFichierJob $job) => $job->chemin === $courrier->fichier_path);
        Queue::assertPushedOn('indexation', IndexCourrierJob::class, fn (IndexCourrierJob $job) => $job->courrier->id === $courrier->id);

        // Vérifie les deux lancements du classement, à la création puis après le texte OCR.
        Queue::assertPushed(IndexCourrierJob::class, 2);

        $composant->assertDontSee('scan.pdf'); // La liste des brouillons est vidée après la finalisation.
    }

    // Vérifie qu'un entrant hors sinistre est rangé sous le dossier d'attente, déplacé plus tard.
    public function test_le_document_dun_courrier_entrant_est_range_sous_en_attente_avant_validation_dga(): void
    {
        Storage::fake('s3');
        Queue::fake([ReplicateFichierJob::class, IndexCourrierJob::class]);

        $agent = $this->utilisateurAvecProfil('Agent');
        Storage::disk('s3')->put('brouillons/uuid-test.pdf', 'contenu du scan');
        $brouillon = $this->brouillon($agent);

        $this->actingAs($agent);

        Livewire::test(RegistrationForm::class, ['brouillonId' => $brouillon->id])
            ->set('form.sens', 'entrant')
            ->set('form.objet', 'Courrier scanné')
            ->set('form.type_document', 'Lettre')
            ->set('nouvellesPiecesJointes', [UploadedFile::fake()->create('copie.pdf', 100, 'application/pdf')])
            ->call('enregistrer')
            ->assertHasNoErrors();

        $courrier = Courrier::firstOrFail();

        $this->assertNull($courrier->service_id);
        $this->assertStringStartsWith("courriers/{$this->anneeCourante()}/_en_attente/{$courrier->numero_reference}.", $courrier->fichier_path);
        Storage::disk('s3')->assertExists($courrier->fichier_path);

        $pieceJointe = $courrier->piecesJointes()->firstOrFail();
        $this->assertStringStartsWith("courriers/{$this->anneeCourante()}/_en_attente/{$courrier->numero_reference}/", $pieceJointe->fichier_path);
        Storage::disk('s3')->assertExists($pieceJointe->fichier_path);
    }

    // Vérifie qu'on peut choisir plusieurs fichiers pour un même courrier.
    public function test_plusieurs_pieces_jointes_peuvent_etre_jointes_en_une_seule_selection(): void
    {
        Storage::fake('s3');
        Queue::fake([ReplicateFichierJob::class]);
        $service = Service::factory()->create(['code' => 'DIR']);
        $this->actingAs($this->utilisateurAvecProfil('Agent'));

        Livewire::test(RegistrationForm::class)
            ->set('form.sens', 'sortant')
            ->set('form.date_mouvement', now()->format('Y-m-d'))
            ->set('form.service_id', $service->id)
            ->set('form.objet', 'Facture et lettre du même expéditeur')
            ->set('form.type_document', 'Lettre')
            ->set('nouvellesPiecesJointes', [
                UploadedFile::fake()->create('facture.pdf', 100, 'application/pdf'),
                UploadedFile::fake()->create('lettre.pdf', 100, 'application/pdf'),
            ])
            ->assertSet('nouvellesPiecesJointes', [])
            ->assertCount('piecesJointes', 2)
            ->call('enregistrer')
            ->assertHasNoErrors();

        $courrier = $service->courriers()->firstOrFail();

        $this->assertEqualsCanonicalizing(['facture.pdf', 'lettre.pdf'], $courrier->piecesJointes()->pluck('nom_original')->all());
        foreach ($courrier->piecesJointes as $pieceJointe) {
            Storage::disk('s3')->assertExists($pieceJointe->fichier_path);
        }
        $this->assertSame(2, CourrierHistorique::where('courrier_id', $courrier->id)->where('action', 'ajout_piece_jointe')->count());
        Queue::assertPushed(ReplicateFichierJob::class, 2);
    }

    // Vérifie qu'on peut choisir les fichiers en plusieurs fois et les retirer avant l'enregistrement.
    public function test_les_pieces_jointes_se_cumulent_et_peuvent_etre_retirees_avant_lenregistrement(): void
    {
        Storage::fake('s3');
        Queue::fake([ReplicateFichierJob::class]);
        $service = Service::factory()->create(['code' => 'DIR']);
        $this->actingAs($this->utilisateurAvecProfil('Agent'));

        Livewire::test(RegistrationForm::class)
            ->set('form.sens', 'sortant')
            ->set('form.date_mouvement', now()->format('Y-m-d'))
            ->set('form.service_id', $service->id)
            ->set('form.objet', 'Courrier avec plusieurs pièces')
            ->set('form.type_document', 'Lettre')
            ->set('nouvellesPiecesJointes', [UploadedFile::fake()->create('erreur.pdf', 100, 'application/pdf')])
            ->set('nouvellesPiecesJointes', [
                UploadedFile::fake()->create('facture.pdf', 100, 'application/pdf'),
                UploadedFile::fake()->image('recu.jpg', 1200, 1600),
            ])
            ->assertCount('piecesJointes', 3)
            ->call('retirerPieceJointe', 0)
            ->assertCount('piecesJointes', 2)
            ->call('enregistrer')
            ->assertHasNoErrors();

        $this->assertEqualsCanonicalizing(['facture.pdf', 'recu.jpg'], $service->courriers()->firstOrFail()->piecesJointes()->pluck('nom_original')->all());
    }

    public function test_un_fichier_au_mauvais_format_est_refuse_sans_toucher_aux_fichiers_deja_choisis(): void
    {
        $this->actingAs($this->utilisateurAvecProfil('Agent'));

        Livewire::test(RegistrationForm::class)
            ->set('nouvellesPiecesJointes', [UploadedFile::fake()->create('facture.pdf', 100, 'application/pdf')])
            ->set('nouvellesPiecesJointes', [UploadedFile::fake()->create('virus.exe', 100, 'application/octet-stream')])
            ->assertHasErrors('piecesJointes')
            ->assertCount('piecesJointes', 1)
            ->assertSet('nouvellesPiecesJointes', []);
    }

    public function test_dix_pieces_jointes_au_maximum(): void
    {
        $this->actingAs($this->utilisateurAvecProfil('Agent'));

        $fichiers = array_map(fn (int $i) => UploadedFile::fake()->create("piece-{$i}.pdf", 10, 'application/pdf'), range(1, 12));

        Livewire::test(RegistrationForm::class)
            ->set('nouvellesPiecesJointes', $fichiers)
            ->assertCount('piecesJointes', 10)
            ->assertHasErrors('piecesJointes');
    }

    public function test_juin_et_juillet_ne_sont_pas_confondus_dans_la_date_du_tampon(): void
    {
        // Distingue juin et juillet, « JUI » étant ambigu.
        $agent = $this->utilisateurAvecProfil('Agent');
        $brouillonJuin = $this->brouillon($agent, ['numero_tampon_detecte' => "NSIA ASSURANCES 5 JUIN '26 09:00:00-1000001"]);

        $this->actingAs($agent);

        Livewire::test(RegistrationForm::class, ['brouillonId' => $brouillonJuin->id])
            ->assertSet('form.date_mouvement', fn ($v) => str_starts_with($v, '2026-06-05'.'T'));
    }

    // Vérifie qu'un tampon invalide retombe sur la date du jour, sans déborder sur le mois suivant.
    public function test_une_date_de_tampon_hors_plage_calendaire_nest_pas_silencieusement_decalee(): void
    {
        $agent = $this->utilisateurAvecProfil('Agent');
        $brouillon = $this->brouillon($agent, [
            'numero_tampon_detecte' => "NSIA ASSURANCES 31 AVR '26 10:26:48-1789553", // Avril n'a que 30 jours.
            'texte_ocr' => 'Texte reconnu sur le scan, sans date au format "le JJ MOIS AAAA".',
        ]);

        $this->actingAs($agent);

        Livewire::test(RegistrationForm::class, ['brouillonId' => $brouillon->id])
            ->assertSet('form.date_mouvement', fn ($v) => str_starts_with($v, now()->format('Y-m-d').'T')); // Ni décalée, ni vide.
    }

    public function test_le_service_et_le_type_sont_proposes_depuis_le_texte_ocr_du_brouillon(): void
    {
        // Vérifie que le moteur de règles propose un service d'après le texte OCR.
        $agent = $this->utilisateurAvecProfil('Agent');
        // Utilise deux services pour prouver que la règle a joué.
        Service::factory()->create(['code' => 'DIR']);
        $sinistres = Service::factory()->create(['code' => 'SIN']);
        RegleClassement::factory()->create([
            'mots_cles' => ['sinistre'],
            'type_document_propose' => 'Réclamation',
            'service_propose_id' => $sinistres->id,
        ]);
        $brouillon = $this->brouillon($agent, ['texte_ocr' => "Objet : Déclaration de sinistre\n\nDéclaration de sinistre automobile suite à un accident."]);

        $this->actingAs($agent);

        Livewire::test(RegistrationForm::class, ['brouillonId' => $brouillon->id])
            ->assertSet('form.objet', 'Déclaration de sinistre')
            ->assertSet('form.service_id', $sinistres->id)
            ->assertSet('form.type_document', 'Réclamation')
            ->assertSet('champsProposesAutomatiquement', true);
    }

    // Vérifie l'écran de chargement pendant l'OCR, retiré et pré-rempli dès sa fin.
    public function test_lecran_de_chargement_saffiche_pendant_lextraction_puis_disparait(): void
    {
        $agent = $this->utilisateurAvecProfil('Agent');
        $brouillon = $this->brouillon($agent, ['ocr_statut' => 'en_cours', 'texte_ocr' => null, 'numero_tampon_detecte' => null]);
        $this->actingAs($agent);

        $test = Livewire::test(RegistrationForm::class, ['brouillonId' => $brouillon->id])
            ->assertSee(__('Extraction du texte et pré-remplissage…'))
            ->assertSee(__('Continuer sans attendre'));

        $brouillon->update(['ocr_statut' => 'reussi', 'texte_ocr' => "Yaoundé, le 07 Janvier 2026\n\nObjet : Défis Actuels\n\nMonsieur,"]);

        $test->call('brouillonOcrTermine')
            ->assertDontSee(__('Extraction du texte et pré-remplissage…'))
            ->assertSet('form.objet', 'Défis Actuels');
    }

    public function test_lobjet_est_extrait_de_la_convention_objet_deux_points(): void
    {
        $agent = $this->utilisateurAvecProfil('Agent');
        $brouillon = $this->brouillon($agent, ['texte_ocr' => "Yaoundé, le 07 Janvier 2026\n\nObjet : Défis Actuels\n\nMonsieur,"]);

        $this->actingAs($agent);

        Livewire::test(RegistrationForm::class, ['brouillonId' => $brouillon->id])
            ->assertSet('form.objet', 'Défis Actuels')
            ->assertSet('champsProposesAutomatiquement', true);
    }

    public function test_le_destinataire_est_propose_depuis_la_civilite_du_texte_ocr(): void
    {
        // Accepte le risque de faux positif sur ce champ.
        $agent = $this->utilisateurAvecProfil('Agent');
        $brouillon = $this->brouillon($agent, [
            'texte_ocr' => "Mardi le 21 Juillet 2026\n\nMonsieur Le Directeur Général de NSIA Assurances\n\nObjet : Défis Actuels\n\nMonsieur,",
        ]);

        $this->actingAs($agent);

        Livewire::test(RegistrationForm::class, ['brouillonId' => $brouillon->id])
            ->assertSet('form.destinataire', 'Monsieur Le Directeur Général de NSIA Assurances')
            ->assertSet('champsProposesAutomatiquement', true);
    }

    public function test_le_destinataire_et_lobjet_sont_proposes_depuis_un_document_sans_mention_objet(): void
    {
        // Vérifie un vrai document dont l'objet n'a pas de mot « Objet ».
        $agent = $this->utilisateurAvecProfil('Agent');
        $brouillon = $this->brouillon($agent, [
            'numero_tampon_detecte' => null,
            'texte_ocr' => "Yaoundé, le 07 Janvier 2026\n\nA\nMonsieur le Directeur Général\nNSIA ASSURANCE\nYaoundé\n\n"
                ."Solutions innovantes : Optimisez votre bureau avec nos fournitures connectées.\n\n"
                ."Monsieur le Directeur Général,\n\nNous vous prions d'accorder une attention particulière à l'étude de notre offre.",
        ]);

        $this->actingAs($agent);

        Livewire::test(RegistrationForm::class, ['brouillonId' => $brouillon->id])
            ->assertSet('form.destinataire', "Monsieur le Directeur Général\nNSIA ASSURANCE\nYaoundé")
            ->assertSet('form.objet', 'Optimisez votre bureau avec nos fournitures connectées.')
            ->assertSet('champsProposesAutomatiquement', true);
    }

    public function test_la_date_par_defaut_est_celle_du_jour_sans_tampon(): void
    {
        // Propose la date du jour sans tampon, plus fiable que la date de rédaction.
        $agent = $this->utilisateurAvecProfil('Agent');
        $brouillon = $this->brouillon($agent, [
            'numero_tampon_detecte' => null,
            'texte_ocr' => "Mardi le 21 Juillet 2026\n\nMonsieur Le Directeur Général de NSIA Assurances\n\nObjet : Défis Actuels",
        ]);

        $this->actingAs($agent);

        Livewire::test(RegistrationForm::class, ['brouillonId' => $brouillon->id])
            ->assertSet('form.date_mouvement', fn ($v) => str_starts_with($v, now()->format('Y-m-d').'T'));
    }

    public function test_le_tampon_reste_prioritaire_sur_la_date_du_jour(): void
    {
        // Garde le tampon détecté, plus fiable que la date du jour.
        $agent = $this->utilisateurAvecProfil('Agent');
        $brouillon = $this->brouillon($agent, [
            'texte_ocr' => 'Objet : Défis Actuels',
        ]);

        $this->actingAs($agent);

        Livewire::test(RegistrationForm::class, ['brouillonId' => $brouillon->id])
            ->assertSet('form.date_mouvement', fn ($v) => str_starts_with($v, '2026-07-21'.'T'));
    }

    public function test_les_bandeaux_a_verifier_ne_fuient_pas_vers_le_courrier_suivant_saisi_a_la_main(): void
    {
        // Vérifie que l'indicateur automatique est remis à zéro après un enregistrement.
        Storage::fake('s3');
        Queue::fake();

        $agent = $this->utilisateurAvecProfil('Agent');
        $service = Service::factory()->create(['code' => 'DIR']);
        Storage::disk('s3')->put('brouillons/uuid-test.pdf', 'contenu du scan');
        $brouillon = $this->brouillon($agent, [
            'numero_tampon_detecte' => null,
            'texte_ocr' => "Mardi le 21 Juillet 2026\n\nMonsieur Le Directeur Général de NSIA Assurances\n\nObjet : Défis Actuels",
        ]);

        $this->actingAs($agent);

        $composant = Livewire::test(RegistrationForm::class, ['brouillonId' => $brouillon->id]);

        $composant->assertSet('champsProposesAutomatiquement', true)
            ->set('form.service_id', $service->id)
            ->set('form.type_document', 'Lettre')
            ->call('enregistrer')
            ->assertHasNoErrors();

        $composant->assertSet('champsProposesAutomatiquement', false);

        // Saisit le deuxième courrier à la main, sans brouillon.
        $composant->set('form.date_mouvement', now()->format('Y-m-d'))
            ->set('form.service_id', $service->id)
            ->set('form.objet', 'Courrier saisi à la main')
            ->set('form.type_document', 'Lettre')
            ->set('form.destinataire', 'Un destinataire tapé au clavier')
            ->set('form.expediteur_organisation', 'Une organisation tapée au clavier');

        $composant->assertDontSee('Proposé automatiquement');
    }

    public function test_le_telephone_et_ladresse_de_lexpediteur_sont_proposes_depuis_le_texte_ocr_du_brouillon(): void
    {
        $agent = $this->utilisateurAvecProfil('Agent');
        $brouillon = $this->brouillon($agent, [
            'texte_ocr' => "ITSC Sarl Cybersécurité — Pentesting\n\nMardi le 21 Juillet 2026\n\nObjet : Défis Actuels\n\nContacts : (00237)658239075 BP 2138 Yaoundé Cameroun",
        ]);

        $this->actingAs($agent);

        Livewire::test(RegistrationForm::class, ['brouillonId' => $brouillon->id])
            ->assertSet('form.expediteur_telephone', '(00237)658239075')
            ->assertSet('form.expediteur_adresse', 'BP 2138 Yaoundé Cameroun')
            ->assertSet('champsProposesAutomatiquement', true);
    }

    public function test_lemail_de_lexpediteur_est_propose_depuis_le_texte_ocr_du_brouillon(): void
    {
        // Vérifie un vrai document dont l'e-mail est en en-tête, sans libellé.
        $agent = $this->utilisateurAvecProfil('Agent');
        $brouillon = $this->brouillon($agent, [
            'texte_ocr' => "info@thebest-group.com\n+237 694 006 485\n\nConcerne : Accompagnement",
        ]);

        $this->actingAs($agent);

        Livewire::test(RegistrationForm::class, ['brouillonId' => $brouillon->id])
            ->assertSet('form.expediteur_email', 'info@thebest-group.com')
            ->assertSet('champsProposesAutomatiquement', true);
    }

    public function test_le_rc_et_le_niu_sont_proposes_depuis_le_texte_ocr_du_brouillon(): void
    {
        $agent = $this->utilisateurAvecProfil('Agent');
        $brouillon = $this->brouillon($agent, [
            'texte_ocr' => "ITSC Sarl Cybersécurité — Pentesting\n\nMardi le 21 Juillet 2026\n\nObjet : Défis Actuels\n\n"
                .'N° RC/YAO/2019/B/433 - Contribuable : M051912784615T - NIU : M051912784615T',
        ]);

        $this->actingAs($agent);

        Livewire::test(RegistrationForm::class, ['brouillonId' => $brouillon->id])
            ->assertSet('form.expediteur_rc', 'RC/YAO/2019/B/433')
            ->assertSet('form.expediteur_niu', 'M051912784615T')
            ->assertSet('champsProposesAutomatiquement', true);
    }

    public function test_lorganisation_expeditrice_est_proposee_depuis_le_texte_ocr_du_brouillon(): void
    {
        $agent = $this->utilisateurAvecProfil('Agent');
        $brouillon = $this->brouillon($agent, [
            'texte_ocr' => "ITSC Sarl Cybersécurité — Pentesting, Analyse de risque réseau - Audit.\n\nMardi le 21 Juillet 2026\n\nMonsieur Le Directeur Général de NSIA Assurances\n\nObjet : Défis Actuels",
        ]);

        $this->actingAs($agent);

        Livewire::test(RegistrationForm::class, ['brouillonId' => $brouillon->id])
            ->assertSet('form.expediteur_organisation', 'ITSC Sarl')
            ->assertSet('champsProposesAutomatiquement', true);
    }

    public function test_le_nom_de_lexpediteur_est_propose_depuis_le_texte_ocr_du_brouillon(): void
    {
        $agent = $this->utilisateurAvecProfil('Agent');
        $brouillon = $this->brouillon($agent, [
            'texte_ocr' => "Objet : Réclamation\n\nJe soussigné Jean Dupont, déclare avoir été victime d'un accident.",
        ]);

        $this->actingAs($agent);

        Livewire::test(RegistrationForm::class, ['brouillonId' => $brouillon->id])
            ->assertSet('form.expediteur_nom', 'Jean Dupont')
            ->assertSet('champsProposesAutomatiquement', true);
    }

    public function test_le_mode_de_reception_est_propose_depuis_le_texte_ocr_du_brouillon(): void
    {
        $agent = $this->utilisateurAvecProfil('Agent');
        $brouillon = $this->brouillon($agent, [
            'texte_ocr' => "De : jean.dupont@gmail.com\nEnvoyé : lundi 3 mars\n\nObjet : Réclamation",
        ]);

        $this->actingAs($agent);

        Livewire::test(RegistrationForm::class, ['brouillonId' => $brouillon->id])
            ->assertSet('form.mode_reception', 'email')
            ->assertSet('modeReceptionProposeAutomatiquement', true);
    }

    public function test_le_mode_de_reception_naffiche_pas_a_verifier_quand_il_nest_pas_propose(): void
    {
        // Vérifie que le mode de réception, rempli par défaut, ne déclenche pas à lui seul « à vérifier ».
        $agent = $this->utilisateurAvecProfil('Agent');
        $brouillon = $this->brouillon($agent, [
            'texte_ocr' => "Objet : Défis Actuels\n\nAucun signal de mode de réception ici.",
        ]);

        $this->actingAs($agent);

        $html = Livewire::test(RegistrationForm::class, ['brouillonId' => $brouillon->id]);

        $html->assertSet('form.objet', 'Défis Actuels')
            ->assertSet('form.mode_reception', 'depot_physique')
            ->assertSet('champsProposesAutomatiquement', true)
            ->assertSet('modeReceptionProposeAutomatiquement', false);

        // Vérifie que les mentions « à vérifier » ont été retirées.
        $this->assertSame(0, substr_count($html->html(), 'à vérifier'), 'plus aucune mention "à vérifier" sur le formulaire');
    }

    public function test_seul_lobjet_propose_naffiche_pas_a_verifier_sur_service_et_type(): void
    {
        // Vérifie que « à vérifier » ne s'affiche pas sur tous les champs quand un seul est proposé.
        $agent = $this->utilisateurAvecProfil('Agent');
        $brouillon = $this->brouillon($agent, ['texte_ocr' => "Objet : Défis Actuels\n\nAucun mot-clé de règle ici."]);

        $this->actingAs($agent);

        $html = Livewire::test(RegistrationForm::class, ['brouillonId' => $brouillon->id]);

        $html->assertSet('form.objet', 'Défis Actuels')
            ->assertSet('form.type_document', '')
            ->assertSet('form.service_id', null)
            ->assertSet('champsProposesAutomatiquement', true);

        // Vérifie qu'il n'y a plus de mention « à vérifier ».
        $occurrences = substr_count($html->html(), 'à vérifier');
        $this->assertSame(0, $occurrences, 'plus aucune mention "à vérifier" sur le formulaire, ni pour l\'objet ni pour service/type restés vides');
    }

    public function test_sans_mention_objet_le_champ_reste_vide(): void
    {
        $agent = $this->utilisateurAvecProfil('Agent');
        $brouillon = $this->brouillon($agent, ['texte_ocr' => 'Un courrier qui ne mentionne jamais explicitement son objet.']);

        $this->actingAs($agent);

        Livewire::test(RegistrationForm::class, ['brouillonId' => $brouillon->id])
            ->assertSet('form.objet', '')
            ->assertSet('champsProposesAutomatiquement', false);
    }

    public function test_aucune_proposition_si_locr_du_brouillon_a_echoue(): void
    {
        $agent = $this->utilisateurAvecProfil('Agent');
        RegleClassement::factory()->create(['mots_cles' => ['sinistre'], 'type_document_propose' => 'Réclamation']);
        $brouillon = $this->brouillon($agent, ['ocr_statut' => 'echec_qualite', 'texte_ocr' => 'sinistre sinistre sinistre']);

        $this->actingAs($agent);

        Livewire::test(RegistrationForm::class, ['brouillonId' => $brouillon->id])
            ->assertSet('champsProposesAutomatiquement', false)
            ->assertSet('form.type_document', '');
    }

    public function test_aucune_regle_ne_correspond_le_formulaire_reste_vide(): void
    {
        $agent = $this->utilisateurAvecProfil('Agent');
        $brouillon = $this->brouillon($agent, ['texte_ocr' => 'Un texte quelconque sans rapport avec une règle configurée.']);

        $this->actingAs($agent);

        Livewire::test(RegistrationForm::class, ['brouillonId' => $brouillon->id])
            ->assertSet('champsProposesAutomatiquement', false)
            ->assertSet('form.type_document', '')
            ->assertSet('form.service_id', null);
    }

    public function test_un_agent_ne_peut_pas_utiliser_le_brouillon_dun_autre(): void
    {
        $agent = $this->utilisateurAvecProfil('Agent');
        $autreAgent = $this->utilisateurAvecProfil('Agent');
        // Vérifie qu'un scan manuel reste personnel à son créateur.
        $brouillon = $this->brouillon($autreAgent);

        $this->actingAs($agent);

        Livewire::test(RegistrationForm::class, ['brouillonId' => $brouillon->id])->assertForbidden();
    }

    // Vérifie qu'un agent peut utiliser un brouillon du dossier surveillé importé par une autre session.
    public function test_un_agent_peut_utiliser_un_brouillon_dossier_surveille_dun_autre(): void
    {
        $agent = $this->utilisateurAvecProfil('Agent');
        $autreAgent = $this->utilisateurAvecProfil('Agent');
        $brouillon = $this->brouillon($autreAgent, ['source' => CourrierBrouillon::SOURCE_DOSSIER_SURVEILLE]);

        $this->actingAs($agent);

        Livewire::test(RegistrationForm::class, ['brouillonId' => $brouillon->id])->assertHasNoErrors();
    }

    public function test_la_soumission_est_bloquee_si_locr_du_brouillon_est_encore_en_cours(): void
    {
        $agent = $this->utilisateurAvecProfil('Agent');
        $service = Service::factory()->create(['code' => 'DIR']);
        $brouillon = $this->brouillon($agent, ['ocr_statut' => 'en_cours', 'texte_ocr' => null]);

        $this->actingAs($agent);

        Livewire::test(RegistrationForm::class, ['brouillonId' => $brouillon->id])
            ->set('form.service_id', $service->id)
            ->set('form.objet', 'Courrier scanné')
            ->set('form.type_document', 'Lettre')
            ->call('enregistrer')
            ->assertHasErrors(['brouillonId']);

        $this->assertDatabaseCount('courriers', 0);
        // Vérifie que le brouillon reste intact.
        $this->assertDatabaseCount('courrier_brouillons', 1);
    }

    // Vérifie qu'un brouillon dont l'OCR n'a pas démarré n'est pas finalisé.
    public function test_la_soumission_est_bloquee_si_locr_du_brouillon_nest_pas_encore_demarre(): void
    {
        $agent = $this->utilisateurAvecProfil('Agent');
        $service = Service::factory()->create(['code' => 'DIR']);
        $brouillon = $this->brouillon($agent, ['ocr_statut' => 'non_traite', 'texte_ocr' => null]);

        $this->actingAs($agent);

        Livewire::test(RegistrationForm::class, ['brouillonId' => $brouillon->id])
            ->set('form.service_id', $service->id)
            ->set('form.objet', 'Courrier scanné')
            ->set('form.type_document', 'Lettre')
            ->call('enregistrer')
            ->assertHasErrors(['brouillonId']);

        $this->assertDatabaseCount('courriers', 0);
        $this->assertDatabaseCount('courrier_brouillons', 1);
    }

    public function test_un_brouillon_deja_finalise_nest_pas_retraite_une_seconde_fois(): void
    {
        // Simule une double soumission, le brouillon étant déjà finalisé.
        Storage::fake('s3');

        $agent = $this->utilisateurAvecProfil('Agent');
        $service = Service::factory()->create(['code' => 'DIR']);
        $brouillon = $this->brouillon($agent, ['finalise_le' => now()]);

        $this->actingAs($agent);

        Livewire::test(RegistrationForm::class, ['brouillonId' => $brouillon->id])
            ->set('form.sens', 'sortant')
            ->set('form.service_id', $service->id)
            ->set('form.objet', 'Courrier scanné')
            ->set('form.type_document', 'Lettre')
            ->call('enregistrer')
            ->assertHasNoErrors();

        $courrier = $service->courriers()->firstOrFail();

        $this->assertNull($courrier->fichier_path, 'un brouillon déjà réclamé par une autre requête n\'est pas re-déplacé');
        // Vérifie que le brouillon déjà finalisé n'est pas supprimé par la seconde tentative.
        $this->assertDatabaseCount('courrier_brouillons', 1);
    }

    // Vérifie que la copie de secours du brouillon est supprimée à la finalisation.
    public function test_la_copie_de_secours_du_brouillon_est_supprimee_a_la_finalisation(): void
    {
        config(['filesystems.disks.s3_backup.bucket' => 'test-backup']);
        Storage::fake('s3');
        Storage::fake('s3_backup');
        Queue::fake([ReplicateFichierJob::class, IndexCourrierJob::class]);

        $agent = $this->utilisateurAvecProfil('Agent');
        $service = Service::factory()->create(['code' => 'DIR']);
        Storage::disk('s3')->put('brouillons/uuid-test.pdf', 'contenu du scan');
        Storage::disk('s3_backup')->put('brouillons/uuid-test.pdf', 'contenu du scan (copie de secours)');
        $brouillon = $this->brouillon($agent);

        $this->actingAs($agent);

        Livewire::test(RegistrationForm::class, ['brouillonId' => $brouillon->id])
            ->set('form.service_id', $service->id)
            ->set('form.objet', 'Courrier scanné')
            ->set('form.type_document', 'Lettre')
            ->call('enregistrer')
            ->assertHasNoErrors();

        Storage::disk('s3_backup')->assertMissing('brouillons/uuid-test.pdf');
    }

    public function test_le_champ_piece_jointe_precise_que_le_scan_est_deja_le_document_principal(): void
    {
        // Vérifie que le scan devient le fichier principal, le champ de pièce jointe servant à autre chose.
        $agent = $this->utilisateurAvecProfil('Agent');
        $brouillon = $this->brouillon($agent);

        $this->actingAs($agent);

        Livewire::test(RegistrationForm::class, ['brouillonId' => $brouillon->id])
            ->assertSee('Fichiers supplémentaires')
            ->assertSee('sera automatiquement rattaché comme document principal')
            ->assertDontSee('Un courrier physique sans copie numérique sera numérisé au Module 2.');
    }

    public function test_le_champ_piece_jointe_garde_son_texte_par_defaut_sans_brouillon(): void
    {
        $agent = $this->utilisateurAvecProfil('Agent');

        $this->actingAs($agent);

        Livewire::test(RegistrationForm::class)
            ->assertSee('Un courrier physique sans copie numérique sera numérisé au Module 2.')
            ->assertDontSee('Fichiers supplémentaires');
    }

    public function test_les_documents_scannes_non_enregistres_sont_listes(): void
    {
        $agent = $this->utilisateurAvecProfil('Agent');
        $autreAgent = $this->utilisateurAvecProfil('Agent');

        $lemien = $this->brouillon($agent, ['nom_original' => 'mon-scan.pdf']);
        // Vérifie qu'un scan manuel reste personnel à son créateur.
        $this->brouillon($autreAgent, ['nom_original' => 'pas-le-mien.pdf']);

        $this->actingAs($agent);

        Livewire::test(RegistrationForm::class)
            ->assertSee('mon-scan.pdf')
            ->assertDontSee('pas-le-mien.pdf');
    }

    // Vérifie qu'un import du dossier surveillé est visible par tout agent.
    public function test_les_imports_dossier_surveille_dun_autre_agent_sont_listes(): void
    {
        $agent = $this->utilisateurAvecProfil('Agent');
        $autreAgent = $this->utilisateurAvecProfil('Agent');

        $this->brouillon($autreAgent, [
            'nom_original' => 'scan-autre-agent.pdf',
            'source' => CourrierBrouillon::SOURCE_DOSSIER_SURVEILLE,
        ]);

        $this->actingAs($agent);

        Livewire::test(RegistrationForm::class)->assertSee('scan-autre-agent.pdf');
    }

    // Permet à un administrateur de découvrir tous les brouillons qu'il peut utiliser.
    public function test_un_administrateur_voit_les_brouillons_de_tous_les_agents(): void
    {
        $admin = $this->utilisateurAvecProfil('Administrateur');
        $agent = $this->utilisateurAvecProfil('Agent');

        $this->brouillon($agent, ['nom_original' => 'scan-agent.pdf']);

        $this->actingAs($admin);

        Livewire::test(RegistrationForm::class)
            ->assertSee('scan-agent.pdf')
            ->assertSee($agent->name);
    }

    // Vérifie la pagination à 10 par page, qui ne masque plus les plus anciens.
    public function test_les_brouillons_sont_pagines_a_dix_par_page(): void
    {
        $agent = $this->utilisateurAvecProfil('Agent');

        // Date explicitement les lignes pour que l'ordre soit déterministe.
        for ($i = 1; $i <= 13; $i++) {
            $this->brouillon($agent, ['nom_original' => "scan-{$i}.pdf"])
                ->forceFill(['created_at' => now()->addSeconds($i)])
                ->save();
        }

        $this->actingAs($agent);

        Livewire::test(RegistrationForm::class)
            ->assertSee('scan-13.pdf') // Le plus récent, page 1.
            ->assertDontSee('scan-1.pdf') // Le plus ancien, page 2.
            ->call('gotoPage', 2, 'brouillonsPage')
            ->assertSee('scan-1.pdf')
            ->assertDontSee('scan-13.pdf');
    }

    // Vérifie qu'un brouillon finalisé ne réapparaît pas dans la liste.
    public function test_un_brouillon_deja_finalise_ne_reapparait_pas_dans_la_liste(): void
    {
        $agent = $this->utilisateurAvecProfil('Agent');
        $this->brouillon($agent, ['nom_original' => 'deja-enregistre.pdf', 'finalise_le' => now()]);

        $this->actingAs($agent);

        Livewire::test(RegistrationForm::class)
            ->assertDontSee('deja-enregistre.pdf');
    }

    // Vérifie que le statut OCR se met à jour en direct à la fin du job.

    public function test_le_statut_ocr_dun_autre_brouillon_en_attente_se_met_a_jour_sans_recharger(): void
    {
        $agent = $this->utilisateurAvecProfil('Agent');
        // Utilise un nom neutre pour que l'assertion sur « (en cours) » soit fiable.
        $autre = $this->brouillon($agent, ['nom_original' => 'document-test.pdf', 'ocr_statut' => 'en_cours']);

        $this->actingAs($agent);

        // Cherche « (en cours) » avec ses parenthèses, pour ne pas confondre avec « Envoi en cours ».
        $component = Livewire::test(RegistrationForm::class)
            ->assertSee('(en cours)');

        // Simule la fin du job pendant que l'agent est sur la page.
        $autre->update(['ocr_statut' => 'reussi']);

        $component->call('brouillonOcrTermine')
            ->assertSee('(reussi)')
            ->assertDontSee('(en cours)');
    }

    public function test_le_bandeau_du_brouillon_selectionne_se_met_aussi_a_jour(): void
    {
        $agent = $this->utilisateurAvecProfil('Agent');
        $brouillon = $this->brouillon($agent, ['ocr_statut' => 'en_cours', 'numero_tampon_detecte' => null]);

        $this->actingAs($agent);

        $component = Livewire::test(RegistrationForm::class, ['brouillonId' => $brouillon->id])
            ->assertSee(__('extraction en cours…'));

        $brouillon->update(['ocr_statut' => 'reussi', 'numero_tampon_detecte' => "NSIA ASSURANCES 21 JUIL '26 10:26:48-1789553"]);

        $component->call('brouillonOcrTermine')
            ->assertDontSee(__('extraction en cours…'))
            // Le numéro du tampon n'est plus affiché (demande du 2026-11-30) ; sa date pré-remplit la date de réception.
            ->assertDontSee("NSIA ASSURANCES 21 JUIL '26 10:26:48-1789553")
            ->assertSet('form.date_mouvement', fn ($v) => str_starts_with($v, '2026-07-21'.'T'));
    }

    // Teste le dossier surveillé sur cette page, avec la logique partagée du service.

    public function test_un_agent_peut_scanner_automatiquement_depuis_le_formulaire_denregistrement(): void
    {
        Storage::fake('s3');
        Queue::fake();

        $agent = $this->utilisateurAvecProfil('Agent');
        $this->actingAs($agent);

        Livewire::test(RegistrationForm::class)
            ->set('document', UploadedFile::fake()->create('scan.pdf', 500, 'application/pdf'))
            ->call('numeriserAutomatique')
            ->assertHasNoErrors()
            ->assertNoRedirect();

        $brouillon = CourrierBrouillon::firstOrFail();

        $this->assertSame($agent->id, $brouillon->cree_par_id);
        Storage::disk('s3')->assertExists($brouillon->fichier_path);
        Queue::assertPushedOn('ocr', ProcessBrouillonOcr::class, fn (ProcessBrouillonOcr $job) => $job->brouillon->id === $brouillon->id);
        Queue::assertPushedOn('replication', ReplicateFichierJob::class, fn (ReplicateFichierJob $job) => $job->chemin === $brouillon->fichier_path);
    }

    public function test_numeriser_automatique_retourne_lid_du_brouillon_pour_le_js(): void
    {
        Storage::fake('s3');
        Queue::fake();

        $this->actingAs($this->utilisateurAvecProfil('Agent'));

        Livewire::test(RegistrationForm::class)
            ->set('document', UploadedFile::fake()->create('scan.pdf', 500, 'application/pdf'))
            ->call('numeriserAutomatique')
            ->assertReturned(function (array $valeur) {
                $brouillon = CourrierBrouillon::firstOrFail();

                return $valeur['brouillonId'] === $brouillon->id
                    && $valeur['nomOriginal'] === 'scan.pdf';
            });
    }

    // Ne teste pas l'accès non autorisé, déjà refusé à l'ouverture de la page.

    public function test_une_image_trop_petite_est_refusee_en_mode_automatique_depuis_lenregistrement(): void
    {
        Storage::fake('s3');

        $this->actingAs($this->utilisateurAvecProfil('Agent'));

        Livewire::test(RegistrationForm::class)
            ->set('document', UploadedFile::fake()->image('photo.jpg', 200, 200))
            ->call('numeriserAutomatique')
            ->assertHasErrors(['document']);

        $this->assertDatabaseCount('courrier_brouillons', 0);
    }

    // Vérifie qu'un import automatique est tracé avec sa source dédiée.
    public function test_le_scan_automatique_est_trace_avec_la_source_dossier_surveille(): void
    {
        Storage::fake('s3');
        Queue::fake();

        $this->actingAs($this->utilisateurAvecProfil('Agent'));

        Livewire::test(RegistrationForm::class)
            ->set('document', UploadedFile::fake()->create('scan.pdf', 500, 'application/pdf'))
            ->call('numeriserAutomatique');

        $this->assertSame(CourrierBrouillon::SOURCE_DOSSIER_SURVEILLE, CourrierBrouillon::firstOrFail()->source);
    }

    // Vérifie qu'un import manuel reste tracé comme manuel.
    public function test_limport_manuel_est_trace_avec_la_source_manuel(): void
    {
        Storage::fake('s3');
        Queue::fake();

        $this->actingAs($this->utilisateurAvecProfil('Agent'));

        Livewire::test(RegistrationForm::class)
            ->set('documentsImportes', [UploadedFile::fake()->create('scan.pdf', 500, 'application/pdf')])
            ->call('importerFichier');

        $this->assertSame(CourrierBrouillon::SOURCE_MANUEL, CourrierBrouillon::firstOrFail()->source);
    }

    // Vérifie qu'on peut sélectionner plusieurs fichiers, le premier devenant le principal.
    public function test_plusieurs_fichiers_importes_en_une_fois_le_premier_devient_le_document_principal(): void
    {
        Storage::fake('s3');
        Queue::fake();

        $this->actingAs($this->utilisateurAvecProfil('Agent'));

        $composant = Livewire::test(RegistrationForm::class)
            ->set('documentsImportes', [
                UploadedFile::fake()->create('lettre.pdf', 300, 'application/pdf'),
                UploadedFile::fake()->create('facture.pdf', 300, 'application/pdf'),
            ])
            ->call('importerFichier')
            ->assertHasNoErrors()
            ->assertSet('documentsImportes', []);

        $lettre = CourrierBrouillon::where('nom_original', 'lettre.pdf')->firstOrFail();
        $facture = CourrierBrouillon::where('nom_original', 'facture.pdf')->firstOrFail();

        $composant
            ->assertSet('brouillonId', $lettre->id)
            ->assertSet('brouillonsSupplementairesIds', [$facture->id])
            ->assertSee('Autres documents de ce courrier');

        $this->assertSame([CourrierBrouillon::SOURCE_MANUEL], CourrierBrouillon::pluck('source')->unique()->values()->all());
        Queue::assertPushed(ProcessBrouillonOcr::class, 2);
    }

    // Vérifie qu'un document en attente joint au courrier devient une pièce jointe.
    public function test_un_document_scanne_joint_devient_une_piece_jointe_a_lenregistrement(): void
    {
        Storage::fake('s3');
        Queue::fake([ReplicateFichierJob::class, IndexCourrierJob::class]);

        $agent = $this->utilisateurAvecProfil('Agent');
        $service = Service::factory()->create(['code' => 'DIR']);
        Storage::disk('s3')->put('brouillons/uuid-test.pdf', 'contenu de la lettre');
        Storage::disk('s3')->put('brouillons/facture.pdf', 'contenu de la facture');
        $principal = $this->brouillon($agent);
        $facture = $this->brouillon($agent, [
            'fichier_path' => 'brouillons/facture.pdf',
            'nom_original' => 'facture.pdf',
            'ocr_statut' => 'non_traite',
            'texte_ocr' => null,
            'numero_tampon_detecte' => null,
        ]);

        $this->actingAs($agent);

        Livewire::test(RegistrationForm::class, ['brouillonId' => $principal->id])
            ->assertSee('Joindre aussi un document scanné en attente')
            ->call('joindreBrouillon', $facture->id)
            ->assertSet('brouillonsSupplementairesIds', [$facture->id])
            ->set('form.sens', 'sortant')
            ->set('form.service_id', $service->id)
            ->set('form.objet', 'Lettre et facture')
            ->set('form.type_document', 'Lettre')
            ->call('enregistrer')
            ->assertHasNoErrors()
            ->assertSet('brouillonsSupplementairesIds', []);

        $courrier = $service->courriers()->firstOrFail();
        $pieceJointe = $courrier->piecesJointes()->sole();

        $this->assertSame('facture.pdf', $pieceJointe->nom_original);
        $this->assertStringStartsWith("courriers/{$this->anneeCourante()}/DIR/{$courrier->numero_reference}/", $pieceJointe->fichier_path);
        Storage::disk('s3')->assertExists($pieceJointe->fichier_path);
        Storage::disk('s3')->assertMissing('brouillons/facture.pdf');
        $this->assertDatabaseCount('courrier_brouillons', 0);
        $this->assertDatabaseHas('courrier_historiques', [
            'courrier_id' => $courrier->id,
            'action' => 'ajout_piece_jointe',
            'commentaire' => 'facture.pdf',
        ]);
        Queue::assertPushedOn('replication', ReplicateFichierJob::class, fn (ReplicateFichierJob $job) => $job->chemin === $pieceJointe->fichier_path);
    }

    // Vérifie qu'un document joint peut devenir le principal, et qu'un document retiré redevient en attente.
    public function test_un_document_joint_peut_devenir_principal_ou_etre_retire(): void
    {
        $agent = $this->utilisateurAvecProfil('Agent');
        $facture = $this->brouillon($agent, ['nom_original' => 'facture.pdf']);
        $lettre = $this->brouillon($agent, ['nom_original' => 'lettre.pdf']);
        $annexe = $this->brouillon($agent, ['nom_original' => 'annexe.pdf']);

        $this->actingAs($agent);

        Livewire::test(RegistrationForm::class, ['brouillonId' => $facture->id])
            ->call('joindreBrouillon', $lettre->id)
            ->call('joindreBrouillon', $annexe->id)
            ->call('utiliserCommePrincipal', $lettre->id)
            ->assertSet('brouillonId', $lettre->id)
            ->assertSet('brouillonsSupplementairesIds', [$facture->id, $annexe->id])
            ->call('retirerBrouillon', $annexe->id)
            ->assertSet('brouillonsSupplementairesIds', [$facture->id])
            // Vérifie que le premier document joint prend la place du principal annulé.
            ->call('annulerDocument')
            ->assertSet('brouillonId', $facture->id)
            ->assertSet('brouillonsSupplementairesIds', []);

        $this->assertDatabaseCount('courrier_brouillons', 3);
        $this->assertSame(0, CourrierBrouillon::whereNotNull('finalise_le')->count());
    }

    // Vérifie qu'un brouillon d'un autre agent ne peut pas être joint, même avec une liste forgée.
    public function test_un_agent_ne_peut_pas_joindre_le_document_scanne_dun_autre_agent(): void
    {
        $agent = $this->utilisateurAvecProfil('Agent');
        $autreAgent = $this->utilisateurAvecProfil('Agent');
        $principal = $this->brouillon($agent);
        $brouillonAutre = $this->brouillon($autreAgent, ['nom_original' => 'autre.pdf']);

        $this->actingAs($agent);

        Livewire::test(RegistrationForm::class, ['brouillonId' => $principal->id])
            ->call('joindreBrouillon', $brouillonAutre->id)
            ->assertForbidden();

        Livewire::test(RegistrationForm::class, ['brouillonId' => $principal->id])
            ->set('brouillonsSupplementairesIds', [$brouillonAutre->id])
            ->assertForbidden();
    }

    public function test_dix_documents_scannes_au_maximum_par_courrier(): void
    {
        Storage::fake('s3');
        Queue::fake();

        $this->actingAs($this->utilisateurAvecProfil('Agent'));

        $fichiers = array_map(fn (int $i) => UploadedFile::fake()->create("scan-{$i}.pdf", 10, 'application/pdf'), range(1, 11));

        Livewire::test(RegistrationForm::class)
            ->set('documentsImportes', $fichiers)
            ->call('importerFichier')
            ->assertHasErrors('documentsImportes')
            ->assertSet('documentsImportes', []);

        $this->assertDatabaseCount('courrier_brouillons', 0);
    }

    // Vérifie le bouton vers « Mes courriers », avec le même droit que la page.
    public function test_le_formulaire_mene_a_mes_courriers_pour_qui_peut_les_voir(): void
    {
        $agent = $this->utilisateurAvecProfil('Agent');
        $this->assertTrue($agent->hasPrivilege('courriers.voir_mes_courriers'), 'privilège par défaut de l\'agent');

        $this->actingAs($agent);
        Livewire::test(RegistrationForm::class)
            ->assertSee(__('Mes courriers'))
            ->assertSeeHtml(e(route('courriers.mes-courriers')));

        $agent->profil->privileges()->detach(Privilege::where('cle', 'courriers.voir_mes_courriers')->value('id'));

        $this->actingAs(User::find($agent->id));
        Livewire::test(RegistrationForm::class)
            ->assertDontSeeHtml(e(route('courriers.mes-courriers')));
    }

    private function anneeCourante(): int
    {
        return (int) now()->year;
    }
}
