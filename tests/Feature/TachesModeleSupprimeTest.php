<?php

namespace Tests\Feature;

use App\Jobs\IndexCourrierJob;
use App\Jobs\ProcessDocumentOcr;
use App\Models\Courrier;
use App\Models\User;
use App\Notifications\CourrierNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\SendQueuedNotifications;
use Tests\TestCase;

// Une tâche relancée après la disparition de son courrier est abandonnée, pas remise en échec.
class TachesModeleSupprimeTest extends TestCase
{
    use RefreshDatabase;

    public function test_taches_et_notifications_abandonnees_si_le_modele_a_disparu(): void
    {
        $courrier = Courrier::create([
            'numero_reference' => 'GEC-1', 'sens' => 'entrant', 'date_mouvement' => now(),
            'objet' => 'O', 'type_document' => 'Lettre', 'mode_reception' => 'email',
        ]);

        $this->assertTrue((new SendQueuedNotifications(User::factory()->create(), new CourrierNotification($courrier, 'affectation')))->deleteWhenMissingModels);
        $this->assertTrue((new IndexCourrierJob($courrier))->deleteWhenMissingModels);
        $this->assertTrue((new ProcessDocumentOcr($courrier))->deleteWhenMissingModels);
    }
}
