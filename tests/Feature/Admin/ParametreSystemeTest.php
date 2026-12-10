<?php

namespace Tests\Feature\Admin;

use App\Livewire\Backend\ParametreSysteme;
use App\Models\Courrier;
use App\Models\ListeReference;
use App\Models\Parametre;
use App\Models\Privilege;
use App\Models\Profil;
use App\Models\Service;
use App\Models\TransfertService;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

// Module 1/5/7 — "Paramètres système". Même privilège que l'ancienne entrée
// "SLA & Alertes" (administration.sla, pas de nouvelle clé).
class ParametreSystemeTest extends TestCase
{
    use RefreshDatabase;

    private function utilisateur(string $profil): User
    {
        return User::factory()->create(['profil_id' => Profil::where('nom', $profil)->value('id')]);
    }

    public function test_un_administrateur_peut_ouvrir_la_page(): void
    {
        $this->actingAs($this->utilisateur('Administrateur'));

        Livewire::test(ParametreSysteme::class)
            ->assertOk()
            ->assertSee('GEC-'.now()->year);
    }

    public function test_un_agent_ne_peut_pas_ouvrir_la_page(): void
    {
        $this->actingAs($this->utilisateur('Agent'));

        Livewire::test(ParametreSysteme::class)->assertForbidden();
    }

    // Même privilège que l'ancien menu "SLA & Alertes" — le retirer retire
    // aussi l'accès à cette page, pas de nouvelle clé créée.
    public function test_le_privilege_administration_sla_gouverne_toujours_la_page(): void
    {
        $admin = $this->utilisateur('Administrateur');
        Privilege::where('cle', 'administration.sla')->firstOrFail()->profils()->detach();
        // Garde-fou Administrateur non applicable ici (ce n'est pas privileges.gerer) —
        // un Administrateur SANS ce privilège précis perd bien l'accès.
        $this->actingAs(User::find($admin->id));

        Livewire::test(ParametreSysteme::class)->assertForbidden();
    }

    public function test_enregistrer_le_format_du_numero_de_reference(): void
    {
        $this->actingAs($this->utilisateur('Administrateur'));

        Livewire::test(ParametreSysteme::class)
            ->set('numeroReferencePrefixe', 'nsia')
            ->set('numeroReferenceChiffresSequence', 4)
            ->call('enregistrer')
            ->assertHasNoErrors();

        $parametre = Parametre::actuel();
        $this->assertSame('NSIA', $parametre->numero_reference_prefixe);
        $this->assertSame(4, $parametre->numero_reference_chiffres_sequence);
    }

    public function test_choisir_le_numero_de_depart_du_prochain_courrier(): void
    {
        $this->actingAs($this->utilisateur('Administrateur'));

        Livewire::test(ParametreSysteme::class)
            ->assertSet('numeroReferenceProchain', '1')
            ->set('numeroReferenceProchain', '1001')
            ->call('enregistrer')
            ->assertHasNoErrors();

        $this->assertSame(1000, (int) \App\Models\NumeroSequence::where('annee', now()->year)->value('dernier_numero'));
        $this->assertSame('GEC-'.now()->year.'-001001', app(\App\Services\NumeroReferenceGenerator::class)->generer());
        $this->assertSame('GEC-'.now()->year.'-001002', app(\App\Services\NumeroReferenceGenerator::class)->generer());
    }

    public function test_le_numero_de_depart_ne_peut_pas_reculer(): void
    {
        $this->actingAs($this->utilisateur('Administrateur'));
        \App\Models\NumeroSequence::create(['annee' => now()->year, 'dernier_numero' => 50]);

        Livewire::test(ParametreSysteme::class)
            ->assertSet('numeroReferenceProchain', '51')
            ->set('numeroReferenceProchain', '40')
            ->call('enregistrer')
            ->assertHasErrors(['numeroReferenceProchain']);

        $this->assertSame(50, (int) \App\Models\NumeroSequence::where('annee', now()->year)->value('dernier_numero'));
    }

    public function test_enregistrer_un_autre_reglage_ne_touche_pas_au_compteur(): void
    {
        $this->actingAs($this->utilisateur('Administrateur'));

        $page = Livewire::test(ParametreSysteme::class);
        // Un courrier est créé pendant que la page est ouverte.
        \App\Models\NumeroSequence::create(['annee' => now()->year, 'dernier_numero' => 7]);

        $page->set('slaJoursDefaut', 12)->call('enregistrer')->assertHasNoErrors();

        $this->assertSame(7, (int) \App\Models\NumeroSequence::where('annee', now()->year)->value('dernier_numero'));
    }

    public function test_enregistrer_les_delais_sla_et_par_type(): void
    {
        $this->actingAs($this->utilisateur('Administrateur'));

        Livewire::test(ParametreSysteme::class)
            ->set('slaJoursDefaut', 15)
            ->set('slaSeuilRisqueJours', 3)
            ->set('slaRelanceJours', 1)
            ->set('slaParType.Réclamation', '5')
            ->set('slaParType.Sinistre', '')
            ->call('enregistrer')
            ->assertHasNoErrors();

        $parametre = Parametre::actuel();
        $this->assertSame(15, $parametre->sla_jours_defaut);
        $this->assertSame(3, $parametre->sla_seuil_risque_jours);
        $this->assertSame(1, $parametre->sla_relance_jours);
        $this->assertSame(['Réclamation' => 5], $parametre->sla_par_type);
    }

    public function test_le_prefixe_est_valide(): void
    {
        $this->actingAs($this->utilisateur('Administrateur'));

        Livewire::test(ParametreSysteme::class)
            ->set('numeroReferencePrefixe', 'GEC ASSU!')
            ->call('enregistrer')
            ->assertHasErrors(['numeroReferencePrefixe']);
    }

    public function test_laperçu_reflete_le_format_saisi_sans_toucher_a_la_vraie_sequence(): void
    {
        $this->actingAs($this->utilisateur('Administrateur'));

        Livewire::test(ParametreSysteme::class)
            ->set('numeroReferencePrefixe', 'NSIA')
            ->set('numeroReferenceChiffresSequence', 4)
            ->assertSee('NSIA-'.now()->year.'-0001');

        // Rien n'a été enregistré (pas d'appel à enregistrer()) — le
        // préfixe réel reste celui par défaut.
        $this->assertSame('GEC', Parametre::actuel()->numero_reference_prefixe);
    }

    // ===== Group A — 5 réglages ex-`const` codées en dur =====

    public function test_enregistrer_les_5_reglages_group_a(): void
    {
        $this->actingAs($this->utilisateur('Administrateur'));

        Livewire::test(ParametreSysteme::class)
            ->set('niveauConfidentialiteMax', 7)
            ->set('scanResolutionMinimale', 800)
            ->set('ocrConfianceMinimale', 60)
            ->set('ocrLongueurMinimaleTexte', 30)
            ->set('dashboardDelaiMoyenPeriodeJours', 120)
            ->call('enregistrer')
            ->assertHasNoErrors();

        $parametre = Parametre::actuel();
        $this->assertSame(7, $parametre->niveau_confidentialite_max);
        $this->assertSame(800, $parametre->scan_resolution_minimale);
        $this->assertSame(60, $parametre->ocr_confiance_minimale);
        $this->assertSame(30, $parametre->ocr_longueur_minimale_texte);
        $this->assertSame(120, $parametre->dashboard_delai_moyen_periode_jours);
    }

    public function test_les_reglages_group_a_sont_bornes(): void
    {
        $this->actingAs($this->utilisateur('Administrateur'));

        Livewire::test(ParametreSysteme::class)
            ->set('ocrConfianceMinimale', 101)
            ->call('enregistrer')
            ->assertHasErrors(['ocrConfianceMinimale']);
    }

    // ===== Group B — listes de référence gérables =====

    public function test_un_administrateur_peut_ajouter_une_valeur_a_une_liste(): void
    {
        $this->actingAs($this->utilisateur('Administrateur'));

        Livewire::test(ParametreSysteme::class)
            ->set('nouveauModeReception', 'Courrier interne')
            ->call('ajouterModeReception')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('listes_reference', [
            'type' => ListeReference::MODE_RECEPTION,
            'valeur' => 'Courrier interne',
            'actif' => true,
            'protege' => false,
        ]);
    }

    public function test_un_agent_ne_peut_pas_ajouter_de_valeur(): void
    {
        $this->actingAs($this->utilisateur('Agent'));

        Livewire::test(ParametreSysteme::class)->assertForbidden();
    }

    public function test_on_ne_peut_pas_ajouter_deux_fois_la_meme_valeur(): void
    {
        $this->actingAs($this->utilisateur('Administrateur'));

        Livewire::test(ParametreSysteme::class)
            ->set('nouvellePriorite', 'urgente')
            ->call('ajouterPriorite')
            ->assertHasErrors(['nouvellePriorite']);
    }

    public function test_renommer_une_valeur_non_protegee(): void
    {
        $this->actingAs($this->utilisateur('Administrateur'));
        $poste = ListeReference::where('type', ListeReference::MODE_RECEPTION)->where('valeur', 'poste')->firstOrFail();

        Livewire::test(ParametreSysteme::class)
            ->call('ouvrirRenommage', $poste->id)
            ->set('renommageListeValeur', 'Courrier postal')
            ->call('enregistrerRenommage')
            ->assertHasNoErrors();

        $this->assertSame('Courrier postal', $poste->fresh()->valeur);
    }

    // "Sinistre" : CourrierForm::estUnSinistre() dépend de la chaîne exacte
    // (comparaison "contient sinistre") — protection appliquée à la fois
    // côté action (défense en profondeur) et côté vue (bouton masqué).
    public function test_une_valeur_protegee_ne_peut_pas_etre_renommee(): void
    {
        $this->actingAs($this->utilisateur('Administrateur'));
        $sinistre = ListeReference::where('type', ListeReference::TYPE_DOCUMENT)->where('valeur', 'Sinistre')->firstOrFail();

        // ouvrirRenommage() refuse silencieusement de préparer l'édition —
        // le formulaire de renommage ne s'ouvre jamais pour une valeur protégée.
        Livewire::test(ParametreSysteme::class)
            ->call('ouvrirRenommage', $sinistre->id)
            ->assertSet('renommageListeId', null);

        $this->assertSame('Sinistre', $sinistre->fresh()->valeur);
    }

    public function test_desactiver_une_valeur_non_protegee(): void
    {
        $this->actingAs($this->utilisateur('Administrateur'));
        $poste = ListeReference::where('type', ListeReference::MODE_RECEPTION)->where('valeur', 'poste')->firstOrFail();

        Livewire::test(ParametreSysteme::class)->call('basculerActif', $poste->id);

        $this->assertFalse($poste->fresh()->actif);
        $this->assertNotContains('poste', ListeReference::valeursActives(ListeReference::MODE_RECEPTION));
    }

    // Empêche un Rule::in([]) qui rejetterait tout nouvel enregistrement —
    // la désactivation ne bloque jamais le renommage/réordonnancement,
    // seulement la mise à zéro totale d'une liste active.
    public function test_on_ne_peut_pas_desactiver_la_derniere_valeur_active_dune_liste(): void
    {
        $this->actingAs($this->utilisateur('Administrateur'));

        foreach (ListeReference::where('type', ListeReference::PRIORITE)->pluck('id') as $id) {
            Livewire::test(ParametreSysteme::class)->call('basculerActif', $id);
        }

        $this->assertSame(1, ListeReference::where('type', ListeReference::PRIORITE)->where('actif', true)->count());
        $this->assertNotEmpty(ListeReference::valeursActives(ListeReference::PRIORITE));
    }

    public function test_une_valeur_protegee_reste_desactivable(): void
    {
        $this->actingAs($this->utilisateur('Administrateur'));
        $fax = ListeReference::where('type', ListeReference::MODE_RECEPTION)->where('valeur', 'fax')->firstOrFail();

        Livewire::test(ParametreSysteme::class)->call('basculerActif', $fax->id);

        $this->assertFalse($fax->fresh()->actif);
        $this->assertTrue($fax->fresh()->protege, 'la protection contre le renommage reste intacte');
    }

    public function test_reordonner_une_liste(): void
    {
        $this->actingAs($this->utilisateur('Administrateur'));
        $lettre = ListeReference::where('type', ListeReference::TYPE_DOCUMENT)->where('valeur', 'Lettre')->firstOrFail();
        $ordreInitial = $lettre->ordre;
        $suivant = ListeReference::where('type', ListeReference::TYPE_DOCUMENT)->where('ordre', $ordreInitial + 1)->firstOrFail();

        Livewire::test(ParametreSysteme::class)->call('deplacerValeur', $lettre->id, 'bas');

        $this->assertSame($ordreInitial + 1, $lettre->fresh()->ordre);
        $this->assertSame($ordreInitial, $suivant->fresh()->ordre);
    }

    // ===== Modèle de décharge =====

    private function rendreDecharge(): string
    {
        $courrier = new Courrier(['numero_reference' => 'GEC-2026-000099', 'sens' => 'entrant', 'date_mouvement' => now(), 'objet' => 'Objet test']);
        $courrier->setRelation('piecesJointes', collect());
        $transfert = new TransfertService(['numero_decharge' => 'ACC-2026-000099', 'statut' => TransfertService::ACCEPTE, 'decide_le' => now()]);
        $transfert->setRelation('service', new Service(['nom' => 'Service Trésorerie']));
        $transfert->setRelation('transferePar', new User(['name' => 'Awa Agent']));
        $transfert->setRelation('decidePar', new User(['name' => 'Paul Responsable']));
        $transfert->setRelation('originalRemisPar', null);
        // Met le signataire de la décharge, que reprend {recu_par}.
        $transfert->setRelation('receptionSigneePar', new User(['name' => 'Paul Responsable']));

        return view('pdf.decharge-remise', ['transfert' => $transfert, 'courrier' => $courrier, 'titreChef' => 'Responsable'])->render();
    }

    public function test_le_modele_de_decharge_se_modifie_et_simprime(): void
    {
        $this->actingAs($this->utilisateur('Administrateur'));

        Livewire::test(ParametreSysteme::class)
            ->assertSee(__('Modèle de décharge'))
            ->set('modeleDecharge.ville', 'Yaoundé')
            ->set('modeleDecharge.titre', 'DÉCHARGE DE REMISE')
            ->set('modeleDecharge.formule', 'Moi, {recu_par} ({service}), atteste avoir reçu de {remis_par} le courrier {reference}. <b>pas de HTML</b>')
            ->set('modeleDecharge.mention', '')
            ->call('enregistrer')
            ->assertHasNoErrors();

        $this->assertSame('Yaoundé', Parametre::actuel()->modeleDecharge()['ville']);

        $html = $this->rendreDecharge();
        $this->assertStringContainsString('Yaoundé, le', $html);
        $this->assertStringContainsString('<h1>DÉCHARGE DE REMISE</h1>', $html);
        $this->assertStringContainsString('Moi, <strong>Paul Responsable</strong> (<strong>Service Trésorerie</strong>), atteste avoir reçu de <strong>Awa Agent</strong> le courrier <strong>GEC-2026-000099</strong>.', $html);
        $this->assertStringContainsString('&lt;b&gt;pas de HTML&lt;/b&gt;', $html, 'le texte saisi est échappé');
        $this->assertStringNotContainsString('servir et valoir', $html, 'une mention vidée disparaît du document');
    }

    public function test_un_champ_obligatoire_du_modele_ne_peut_pas_etre_vide(): void
    {
        $this->actingAs($this->utilisateur('Administrateur'));

        Livewire::test(ParametreSysteme::class)
            ->set('modeleDecharge.formule', '')
            ->call('enregistrer')
            ->assertHasErrors('modeleDecharge.formule');
    }

    public function test_retablir_le_modele_de_decharge_par_defaut(): void
    {
        $this->actingAs($this->utilisateur('Administrateur'));
        Parametre::actuel()->update(['decharge_modele' => ['titre' => 'AUTRE TITRE'] + Parametre::modeleDechargeParDefaut()]);
        Parametre::invaliderCache();

        Livewire::test(ParametreSysteme::class)
            ->assertSet('modeleDecharge.titre', 'AUTRE TITRE')
            ->call('retablirModeleDecharge')
            ->assertSet('modeleDecharge.titre', 'DÉCHARGE')
            ->call('enregistrer');

        $this->assertSame('DÉCHARGE', Parametre::actuel()->modeleDecharge()['titre']);
    }

    public function test_le_format_du_numero_de_decharge_se_regle_ici(): void
    {
        $this->actingAs($this->utilisateur('Administrateur'));

        Livewire::test(ParametreSysteme::class)
            ->set('dechargeNumeroPrefixe', 'dch')
            ->set('dechargeNumeroChiffres', 4)
            ->assertSee('DCH-'.now()->year.'-')
            ->call('enregistrer')
            ->assertHasNoErrors();

        $parametres = Parametre::actuel();
        $this->assertSame('DCH', $parametres->decharge_numero_prefixe);
        $this->assertSame(sprintf('DCH-%d-0012', now()->year), $parametres->formaterNumeroDecharge(12));

        Livewire::test(ParametreSysteme::class)
            ->set('dechargeNumeroPrefixe', 'D-1')
            ->call('enregistrer')
            ->assertHasErrors('dechargeNumeroPrefixe');
    }

    // Erreur réelle (« Property [$dechargeNumeroChiffres] not found
    // on component ») : vider un champ « chiffres » (wire:model.live) faisait
    // retirer la propriété entière par Livewire, puis l'aperçu plantait.
    public function test_vider_un_champ_chiffres_ne_plante_pas_lapercu(): void
    {
        $this->actingAs($this->utilisateur('Administrateur'));

        Livewire::test(ParametreSysteme::class)
            ->set('dechargeNumeroChiffres', '')
            ->set('numeroReferenceChiffresSequence', '')
            ->assertOk()
            ->assertSee('ACC-'.now()->year.'-')
            ->call('enregistrer')
            ->assertHasErrors(['dechargeNumeroChiffres', 'numeroReferenceChiffresSequence']);
    }

    public function test_vider_un_champ_numerique_donne_une_erreur_de_saisie(): void
    {
        $this->actingAs($this->utilisateur('Administrateur'));

        Livewire::test(ParametreSysteme::class)
            ->set('slaJoursDefaut', '')
            ->set('ocrConfianceMinimale', '')
            ->call('enregistrer')
            ->assertHasErrors(['slaJoursDefaut', 'ocrConfianceMinimale']);
    }

    public function test_lapercu_du_modele_est_reserve_au_privilege_de_la_page(): void
    {
        $modele = ['modele' => ['titre' => 'APERÇU'] + Parametre::modeleDechargeParDefaut()];

        $this->actingAs($this->utilisateur('Administrateur'))
            ->post(route('admin.parametres.decharge.apercu'), $modele)
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        $this->actingAs($this->utilisateur('Agent'))
            ->post(route('admin.parametres.decharge.apercu'), $modele)
            ->assertForbidden();
    }
}
