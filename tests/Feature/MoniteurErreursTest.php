<?php

namespace Tests\Feature;

use App\Livewire\Backend\MoniteurErreurs;
use App\Models\JournalErreur;
use App\Models\Profil;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

// Page « Moniteur d'erreurs » : enregistrement des erreurs, filtres, pastille et accès.
class MoniteurErreursTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['profil_id' => Profil::where('nom', 'Administrateur')->value('id')]);
    }

    public function test_page_refusee_sans_le_privilege(): void
    {
        $this->actingAs(User::factory()->create());

        Livewire::test(MoniteurErreurs::class)->assertForbidden();
    }

    public function test_une_page_introuvable_est_journalisee_en_4xx(): void
    {
        $this->actingAs($this->admin())->get('/page-qui-nexiste-pas')->assertNotFound();

        $this->assertSame(1, JournalErreur::where('code', 404)->count());
    }

    public function test_origine_dans_le_code(): void
    {
        $base = base_path();
        $vendor = JournalErreur::make(['fichier' => $base.'\\vendor\\laravel\\x.php:10', 'trace' => "#0 {$base}\\vendor\\a.php(5): x\n#1 {$base}\\app\\Livewire\\Backend\\ShowCourrier.php(42): y"]);
        $this->assertSame('app/Livewire/Backend/ShowCourrier.php:42', $vendor->origine());

        $vue = JournalErreur::make(['message' => "Undefined variable \$x (View: {$base}\\resources\\views\\livewire\\frontend\\dashboard.blade.php)"]);
        $this->assertSame('resources/views/livewire/frontend/dashboard.blade.php', $vue->origine());

        $horsCode = JournalErreur::make(['fichier' => $base.'\\vendor\\laravel\\Filesystem.php:237', 'trace' => "#0 {$base}\\vendor\\a.php(5): x"]);
        $this->assertNull($horsCode->origine());
    }

    public function test_maintenance_reservee_et_limitee(): void
    {
        $this->actingAs($this->admin());

        Livewire::test(MoniteurErreurs::class)
            ->assertSee('Maintenance')
            ->call('maintenance', 'workers')->assertSet('resultatMaintenance', fn ($s) => str_contains($s, 'queue:restart'))
            ->call('maintenance', 'optimiser')->assertSet('resultatMaintenance', fn ($s) => str_contains($s, 'production'))
            ->call('maintenance', 'migrate:fresh')->assertForbidden();

        $this->assertFalse(app()->configurationIsCached());
    }

    public function test_lancer_les_ocr_en_attente(): void
    {
        \Illuminate\Support\Facades\Queue::fake();
        $this->actingAs($this->admin());
        $base = ['sens' => 'entrant', 'date_mouvement' => now(), 'objet' => 'O', 'type_document' => 'Lettre', 'mode_reception' => 'email', 'fichier_path' => 'x.pdf'];
        \App\Models\Courrier::create($base + ['numero_reference' => 'GEC-1', 'ocr_statut' => 'echec']);
        \App\Models\Courrier::create($base + ['numero_reference' => 'GEC-2', 'ocr_statut' => 'reussi']);
        \App\Models\Courrier::create($base + ['numero_reference' => 'GEC-3', 'ocr_statut' => 'echec_qualite']);

        Livewire::test(MoniteurErreurs::class)
            ->assertSet('ocrEnAttente', 1)
            ->call('maintenance', 'ocr')
            ->assertSet('resultatMaintenance', fn ($s) => str_contains($s, '1 courrier'));

        \Illuminate\Support\Facades\Queue::assertPushedOn('ocr', \App\Jobs\ProcessDocumentOcr::class);
        \Illuminate\Support\Facades\Queue::assertPushed(\App\Jobs\ProcessDocumentOcr::class, 1);
    }

    public function test_filtres_pastille_et_vidage(): void
    {
        JournalErreur::create(['code' => 500, 'exception' => 'Error', 'message' => 'Boom serveur', 'url' => '/x']);
        JournalErreur::create(['code' => 403, 'exception' => 'AuthorizationException', 'message' => 'Refusé', 'url' => '/y']);

        $admin = $this->admin();
        $this->actingAs($admin);
        $this->assertSame(2, JournalErreur::nonVues());
        $this->get('/dashboard')->assertSee('Moniteur d');

        Livewire::test(MoniteurErreurs::class)
            ->assertSee('Boom serveur')->assertSee('Refusé')
            ->set('niveau', 'serveur')->assertSee('Boom serveur')->assertDontSee('Refusé')
            ->set('niveau', 'client')->assertSee('Refusé')->assertDontSee('Boom serveur')
            ->set('niveau', '')->set('recherche', 'Boom')->assertDontSee('Refusé')
            ->call('voir', JournalErreur::where('code', 500)->value('id'))->assertSee('Boom serveur')
            ->call('vider')->assertSee('Aucune erreur');

        $this->assertSame(0, JournalErreur::count());
    }
}
