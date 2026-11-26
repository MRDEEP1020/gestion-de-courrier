<?php

namespace Tests\Feature;

use App\Livewire\Backend\ShowCourrier;
use App\Models\Courrier;
use App\Models\CourrierSuivi;
use App\Models\Profil;
use App\Models\Service;
use App\Models\User;
use App\Notifications\CourrierNotification;
use App\Services\WorkflowService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

// un service de suivi (ex. Courtage) garde la lecture et les
// notifications d'un courrier qu'il transmet à un autre service.
class SuiviTransmissionTest extends TestCase
{
    use RefreshDatabase;

    private function responsable(): User
    {
        return User::factory()->create(['profil_id' => Profil::where('nom', 'Responsable de service')->firstOrFail()->id]);
    }

    public function test_le_service_de_suivi_garde_la_lecture_et_est_prevenu(): void
    {
        Notification::fake();
        $respCourtage = $this->responsable();
        $respAutre = $this->responsable();
        $courtage = Service::factory()->create(['nom' => 'Département Courtage', 'responsable_id' => $respCourtage->id, 'suivi_transmissions' => true]);
        $autre = Service::factory()->create(['responsable_id' => $respAutre->id]);
        $courrier = Courrier::create([
            'numero_reference' => 'GEC-2026-777001', 'sens' => 'entrant', 'date_mouvement' => now(), 'objet' => 'Contrat',
            'type_document' => 'Lettre', 'mode_reception' => 'email', 'service_id' => $courtage->id, 'statut' => 'enregistre',
        ]);

        $workflow = app(WorkflowService::class);
        $workflow->transmettreAUnite($courrier, $autre, $respCourtage);

        $this->assertTrue(CourrierSuivi::where('courrier_id', $courrier->id)->where('service_id', $courtage->id)->exists());

        // Lecture seule : il ouvre la fiche, voit le bandeau, mais aucune action de circuit.
        $this->actingAs($respCourtage);
        Livewire::test(ShowCourrier::class, ['courrierId' => $courrier->id])->assertSee('Vous suivez ce courrier');
        $this->assertFalse($respCourtage->can('affecter', $courrier->fresh()));
        $this->assertTrue(Courrier::visiblePar($respCourtage)->whereKey($courrier->id)->exists());

        // Étape suivante (affectation par le nouveau service) : le suiveur est prévenu.
        $collab = User::factory()->create(['profil_id' => Profil::where('nom', 'Collaborateur')->firstOrFail()->id]);
        $workflow->affecter($courrier->fresh(), $collab, $respAutre);
        Notification::assertSentTo($respCourtage, CourrierNotification::class, fn ($n) => $n->action === 'suivi');
    }

    public function test_un_service_sans_suivi_perd_la_main_comme_avant(): void
    {
        $respA = $this->responsable();
        $respB = $this->responsable();
        $a = Service::factory()->create(['responsable_id' => $respA->id]);
        $b = Service::factory()->create(['responsable_id' => $respB->id]);
        $courrier = Courrier::create([
            'numero_reference' => 'GEC-2026-777002', 'sens' => 'entrant', 'date_mouvement' => now(), 'objet' => 'X',
            'type_document' => 'Lettre', 'mode_reception' => 'email', 'service_id' => $a->id, 'statut' => 'enregistre',
        ]);

        app(WorkflowService::class)->transmettreAUnite($courrier, $b, $respA);

        $this->assertSame(0, CourrierSuivi::count());
        $this->assertFalse(Courrier::visiblePar($respA)->whereKey($courrier->id)->exists());
    }

    // « Le chef l'envoie à son collaborateur, le collaborateur l'envoie au
    // service concerné et fait le suivi. »
    public function test_le_collaborateur_oriente_le_courrier_et_en_fait_le_suivi(): void
    {
        Notification::fake();
        $profilCollab = Profil::where('nom', 'Collaborateur')->firstOrFail();
        $chef = $this->responsable();
        $collab = User::factory()->create(['profil_id' => $profilCollab->id]);
        $respAutre = $this->responsable();
        $collabAutre = User::factory()->create(['profil_id' => $profilCollab->id]);
        $courtage = Service::factory()->create(['responsable_id' => $chef->id, 'suivi_transmissions' => true]);
        $autre = Service::factory()->create(['responsable_id' => $respAutre->id]);
        $courrier = Courrier::create([
            'numero_reference' => 'GEC-2026-777003', 'sens' => 'entrant', 'date_mouvement' => now(), 'objet' => 'Police',
            'type_document' => 'Lettre', 'mode_reception' => 'email', 'service_id' => $courtage->id, 'statut' => 'enregistre',
        ]);
        $workflow = app(WorkflowService::class);

        // 1. Le chef affecte à son collaborateur.
        $workflow->affecter($courrier, $collab, $chef);
        $courrier = $courrier->fresh();
        $this->assertTrue($collab->can('orienter', $courrier));
        $this->assertFalse($chef->can('orienter', $courrier));

        // 2. Le collaborateur l'envoie au service concerné.
        $workflow->orienterVersService($courrier, $autre, $collab);
        $courrier = $courrier->fresh();
        $this->assertSame('enregistre', $courrier->statut);
        $this->assertSame($autre->id, $courrier->service_id);
        $this->assertSame($collab->id, CourrierSuivi::where('courrier_id', $courrier->id)->value('user_id'));
        $this->assertFalse($collab->can('orienter', $courrier));
        Notification::assertSentTo($respAutre, CourrierNotification::class, fn ($n) => $n->action === 'transmission');

        // 3. Il en fait le suivi : lecture, notification à chaque étape, relance.
        $this->assertTrue(Courrier::visiblePar($collab)->whereKey($courrier->id)->exists());
        // « À affecter » chez le service : le suivi relance déjà son responsable (le chef aussi).
        $this->assertTrue($collab->can('relancer', $courrier->fresh()));
        $this->assertTrue($chef->can('relancer', $courrier->fresh()));
        $this->assertFalse($collabAutre->can('relancer', $courrier->fresh()));
        $this->assertSame($respAutre->id, $workflow->relancer($courrier->fresh(), $collab, 'Merci de traiter')->id);
        Notification::assertSentTo($respAutre, CourrierNotification::class, fn ($n) => $n->action === 'relance');

        $workflow->affecter($courrier, $collabAutre, $respAutre);
        Notification::assertSentTo($collab, CourrierNotification::class, fn ($n) => $n->action === 'suivi');
        $this->assertTrue($collab->can('relancer', $courrier->fresh()));
        $this->assertSame($collabAutre->id, $workflow->relancer($courrier->fresh(), $collab)->id);

        // Une fois le courrier traité, plus de relance.
        Courrier::whereKey($courrier->id)->update(['statut' => 'traite']);
        $this->assertFalse($collab->can('relancer', $courrier->fresh()));
        $this->assertFalse($chef->can('relancer', $courrier->fresh()));
    }
}
