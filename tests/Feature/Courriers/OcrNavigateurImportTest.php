<?php

namespace Tests\Feature\Courriers;

use App\Jobs\ProcessBrouillonOcr;
use App\Livewire\Backend\ScanPremier;
use App\Models\CourrierBrouillon;
use App\Models\Profil;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

// Lecture des scans du dossier surveillé dans le navigateur de l'agent (OCR_NAVIGATEUR), le serveur restant le secours.
class OcrNavigateurImportTest extends TestCase
{
    use RefreshDatabase;

    private function agent(string $profil = 'Agent'): User
    {
        return User::factory()->create(['profil_id' => Profil::firstOrCreate(['nom' => $profil])->id]);
    }

    private function brouillon(User $auteur, string $statut = 'en_cours'): CourrierBrouillon
    {
        return CourrierBrouillon::create([
            'cree_par_id' => $auteur->id, 'fichier_path' => 'brouillons/scan.pdf', 'nom_original' => 'scan.pdf',
            'type_mime' => 'application/pdf', 'ocr_statut' => $statut, 'source' => CourrierBrouillon::SOURCE_DOSSIER_SURVEILLE,
        ]);
    }

    public function test_avec_l_option_le_serveur_ne_lit_pas_le_scan_et_le_laisse_en_cours(): void
    {
        config(['services.ocr.navigateur' => true]);
        Storage::fake('s3');
        Queue::fake();
        $this->actingAs($this->agent());

        $resultat = Livewire::test(ScanPremier::class)
            ->set('document', UploadedFile::fake()->create('scan.pdf', 500, 'application/pdf'))
            ->call('numeriserAutomatique')
            ->assertHasNoErrors()
            ->effects['returns'][0] ?? [];

        $this->assertTrue($resultat['ocrNavigateur']);
        $this->assertSame('en_cours', CourrierBrouillon::firstOrFail()->ocr_statut);
        Queue::assertNotPushed(ProcessBrouillonOcr::class);
    }

    public function test_sans_l_option_le_serveur_lit_toujours_le_scan(): void
    {
        config(['services.ocr.navigateur' => false]);
        Storage::fake('s3');
        Queue::fake();
        $this->actingAs($this->agent());

        Livewire::test(ScanPremier::class)
            ->set('document', UploadedFile::fake()->create('scan.pdf', 500, 'application/pdf'))
            ->call('numeriserAutomatique');

        Queue::assertPushedOn('ocr', ProcessBrouillonOcr::class);
    }

    public function test_le_texte_lu_par_le_navigateur_est_enregistre_comme_celui_du_serveur(): void
    {
        config(['services.ocr.navigateur' => true]);
        Event::fake();
        $agent = $this->agent();
        $brouillon = $this->brouillon($agent);
        $texte = str_repeat('Demande de remboursement des frais médicaux. ', 10);

        $this->actingAs($agent)->postJson(route('brouillons.ocr', $brouillon), ['texte' => $texte, 'confiance' => 94])
            ->assertOk()->assertJson(['statut' => 'reussi']);

        $brouillon->refresh();
        $this->assertSame('reussi', $brouillon->ocr_statut);
        $this->assertSame(94, $brouillon->ocr_confiance);
        $this->assertSame(trim($texte), $brouillon->texte_ocr);
    }

    public function test_un_texte_trop_court_ou_peu_fiable_est_un_echec_de_qualite(): void
    {
        config(['services.ocr.navigateur' => true]);
        Event::fake();
        $agent = $this->agent();
        $brouillon = $this->brouillon($agent);

        $this->actingAs($agent)->postJson(route('brouillons.ocr', $brouillon), ['texte' => 'ab', 'confiance' => 12])->assertOk();

        $this->assertSame('echec_qualite', $brouillon->refresh()->ocr_statut);
    }

    public function test_un_echec_de_lecture_remet_le_document_au_serveur(): void
    {
        config(['services.ocr.navigateur' => true]);
        Queue::fake();
        $agent = $this->agent();
        $brouillon = $this->brouillon($agent);

        $this->actingAs($agent)->postJson(route('brouillons.ocr', $brouillon), ['echec' => true])->assertStatus(202);

        Queue::assertPushedOn('ocr', ProcessBrouillonOcr::class, fn (ProcessBrouillonOcr $job) => $job->brouillon->id === $brouillon->id);
    }

    public function test_seul_l_auteur_du_scan_peut_deposer_son_texte(): void
    {
        config(['services.ocr.navigateur' => true]);
        $brouillon = $this->brouillon($this->agent());

        $this->actingAs($this->agent())->postJson(route('brouillons.ocr', $brouillon), ['texte' => 'faux', 'confiance' => 99])->assertForbidden();

        $this->assertNull($brouillon->refresh()->texte_ocr);
    }

    public function test_un_second_envoi_est_refuse(): void
    {
        config(['services.ocr.navigateur' => true]);
        Event::fake();
        $agent = $this->agent();
        $brouillon = $this->brouillon($agent);
        $texte = str_repeat('Texte lisible et assez long pour réussir. ', 10);

        $this->actingAs($agent)->postJson(route('brouillons.ocr', $brouillon), ['texte' => $texte, 'confiance' => 90])->assertOk();
        $this->actingAs($agent)->postJson(route('brouillons.ocr', $brouillon), ['texte' => 'autre', 'confiance' => 90])->assertStatus(409);

        $this->assertSame(trim($texte), $brouillon->refresh()->texte_ocr);
    }

    public function test_un_texte_demesure_ou_une_confiance_invalide_est_refuse(): void
    {
        config(['services.ocr.navigateur' => true]);
        $agent = $this->agent();
        $brouillon = $this->brouillon($agent);

        $this->actingAs($agent)->postJson(route('brouillons.ocr', $brouillon), ['texte' => str_repeat('a', 300001), 'confiance' => 50])->assertStatus(422);
        $this->actingAs($agent)->postJson(route('brouillons.ocr', $brouillon), ['texte' => 'abc', 'confiance' => 150])->assertStatus(422);
    }

    public function test_la_route_n_existe_pas_quand_l_option_est_coupee(): void
    {
        config(['services.ocr.navigateur' => false]);
        $agent = $this->agent();

        $this->actingAs($agent)->postJson(route('brouillons.ocr', $this->brouillon($agent)), ['texte' => 'abc', 'confiance' => 90])->assertNotFound();
    }
}
