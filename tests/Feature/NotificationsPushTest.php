<?php

namespace Tests\Feature;

use App\Models\Courrier;
use App\Models\User;
use App\Notifications\CourrierNotification;
use App\Services\NotificationPreferenceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use NotificationChannels\WebPush\PushSubscription;
use App\Notifications\CanalPush;
use Tests\TestCase;

// Notifications push (PWA) : abonnement de l'appareil, poste partagé, canal et confidentialité du texte affiché.
class NotificationsPushTest extends TestCase
{
    use RefreshDatabase;

    private const ENDPOINT = 'https://fcm.googleapis.com/fcm/send/abc123';

    private function abonnement(): array
    {
        return ['endpoint' => self::ENDPOINT, 'keys' => ['p256dh' => 'cle-publique', 'auth' => 'jeton'], 'encodage' => 'aes128gcm'];
    }

    public function test_abonnement_et_desabonnement_de_l_appareil(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->postJson('/push/abonnement', $this->abonnement())->assertOk()->assertJson(['actif' => true]);
        $this->assertTrue($user->pushSubscriptions()->where('endpoint', self::ENDPOINT)->exists());

        $this->deleteJson('/push/abonnement', ['endpoint' => self::ENDPOINT])->assertOk();
        $this->assertFalse($user->pushSubscriptions()->exists());
    }

    public function test_adresse_non_https_refusee(): void
    {
        $this->actingAs(User::factory()->create())
            ->postJson('/push/abonnement', ['endpoint' => 'http://exemple.test/x'] + $this->abonnement())
            ->assertUnprocessable();
    }

    public function test_poste_partage_l_abonnement_d_une_autre_personne_est_retire(): void
    {
        $a = User::factory()->create();
        $b = User::factory()->create();
        $a->updatePushSubscription(self::ENDPOINT, 'k', 't', 'aes128gcm');

        $this->actingAs($b)->postJson('/push/verifier', ['endpoint' => self::ENDPOINT])->assertJson(['actif' => false]);

        $this->assertNull(PushSubscription::findByEndpoint(self::ENDPOINT));
    }

    public function test_le_canal_push_ne_part_que_vers_un_appareil_active(): void
    {
        $user = User::factory()->create();
        $service = app(NotificationPreferenceService::class);

        $this->assertNotContains(CanalPush::class, $service->canaux($user, 'courriers'));

        $user->updatePushSubscription(self::ENDPOINT, 'k', 't', 'aes128gcm');

        $this->assertContains(CanalPush::class, $service->canaux($user->fresh(), 'courriers'));
    }

    // Demande du 2026-11-25 : push toujours actif, chaque page connectée porte le bandeau d'invitation (à la WhatsApp Web),
    // que le navigateur n'affiche que tant qu'il n'a pas autorisé les notifications.
    public function test_chaque_page_connectee_porte_le_bandeau_d_invitation_aux_notifications(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('profile.edit'))
            ->assertOk()
            ->assertSee('x-data="gecPushBanniere()"', false)
            ->assertSee('Activer les notifications sur cet ordinateur');
    }

    // Régression du 2026-11-24 : le canal se construisait dans le test d'essai mais pas pour les vraies notifications.
    public function test_une_vraie_notification_passe_par_le_canal_push_sans_planter(): void
    {
        $this->assertInstanceOf(CanalPush::class, app(\Illuminate\Notifications\ChannelManager::class)->driver(CanalPush::class));

        $user = User::factory()->create();
        $user->updatePushSubscription(self::ENDPOINT, 'cle-invalide', 'jeton', 'aes128gcm');
        $courrier = Courrier::create([
            'numero_reference' => 'GEC-9', 'sens' => 'entrant', 'date_mouvement' => now(),
            'objet' => 'O', 'type_document' => 'Lettre', 'mode_reception' => 'email',
        ]);

        // L'envoi échoue (clé factice) mais n'empêche ni la cloche ni le reste de la notification.
        $user->notifyNow(new CourrierNotification($courrier, 'affectation'));

        $this->assertSame(1, $user->notifications()->count());
    }

    public function test_l_objet_d_un_courrier_confidentiel_n_apparait_jamais(): void
    {
        $user = User::factory()->create();
        $base = ['sens' => 'entrant', 'date_mouvement' => now(), 'type_document' => 'Lettre', 'mode_reception' => 'email'];
        $normal = Courrier::create($base + ['numero_reference' => 'GEC-1', 'objet' => 'Offre de services', 'confidentialite' => 1]);
        $secret = Courrier::create($base + ['numero_reference' => 'GEC-2', 'objet' => 'Dossier disciplinaire', 'confidentialite' => 3]);

        $visible = (new CourrierNotification($normal, 'affectation'))->toWebPush($user, null)->toArray();
        $cache = (new CourrierNotification($secret, 'affectation'))->toWebPush($user, null)->toArray();

        $this->assertStringContainsString('Offre de services', $visible['body']);
        $this->assertStringNotContainsString('Dossier disciplinaire', $cache['body']);
        // Lien d'accès limité à ce seul courrier quand on n'est pas connecté (voir LienConnexionTest).
        $this->assertStringContainsString("/acces/{$user->id}/{$secret->id}", $cache['data']['url']);
    }

    private function courrier(array $attributs = []): Courrier
    {
        return Courrier::create($attributs + [
            'numero_reference' => 'GEC-2026-038', 'sens' => 'entrant', 'date_mouvement' => now(),
            'objet' => 'Offre de services', 'type_document' => 'Lettre', 'mode_reception' => 'email', 'confidentialite' => 1,
        ]);
    }

    // Présentation du 2026-11-24 : titre court de l'événement, puis référence · objet, auteur, et deux boutons.
    public function test_la_notification_push_a_un_titre_court_des_lignes_et_deux_boutons(): void
    {
        $user = User::factory()->create();
        $agent = User::factory()->create(['name' => 'Agent Test']);

        $push = (new CourrierNotification($this->courrier(), 'transfert', null, $agent))->toWebPush($user, null)->toArray();

        $this->assertSame('Courrier à accepter', $push['title']);
        $this->assertSame("GEC-2026-038 · Offre de services\nPar Agent Test", $push['body']);
        $this->assertSame(['ouvrir', 'toutes'], array_column($push['actions'], 'action'));
        $this->assertSame(route('notifications.index'), $push['data']['toutes']);
        $this->assertArrayNotHasKey('requireInteraction', $push);
        $this->assertStringContainsString('/apple-touch-icon.png?v=', $push['icon']);
    }

    public function test_le_commentaire_ne_s_affiche_que_pour_un_courrier_non_confidentiel(): void
    {
        $user = User::factory()->create();

        $visible = (new CourrierNotification($this->courrier(), 'commentaire', 'Merci de rappeler le client'))->toWebPush($user, null)->toArray();
        $cache = (new CourrierNotification($this->courrier(['numero_reference' => 'GEC-2026-039', 'confidentialite' => 3]), 'commentaire', 'Merci de rappeler le client'))->toWebPush($user, null)->toArray();

        $this->assertStringContainsString('« Merci de rappeler le client »', $visible['body']);
        $this->assertStringNotContainsString('rappeler', $cache['body']);
        $this->assertStringContainsString('GEC-2026-039 · Courrier confidentiel', $cache['body']);
    }

    public function test_un_courrier_en_retard_reste_a_l_ecran_et_une_echeance_proche_non(): void
    {
        $user = User::factory()->create();
        // La date limite est calculée par le modèle (délais SLA) : on lit celle qu'il a retenue.
        $courrier = $this->courrier();

        $retard = (new \App\Notifications\CourrierEnRetardNotification($courrier, true))->toWebPush($user, null);
        $proche = (new \App\Notifications\CourrierEnRetardNotification($courrier, false))->toWebPush($user, null)->toArray();

        $this->assertSame('Courrier en retard', $retard->toArray()['title']);
        $this->assertTrue($retard->toArray()['requireInteraction']);
        $this->assertSame(['urgency' => 'high'], $retard->getOptions());
        $this->assertStringContainsString('Date limite : '.$courrier->fresh()->date_limite->format('d/m/Y'), $retard->toArray()['body']);
        $this->assertSame('Échéance proche', $proche['title']);
        $this->assertArrayNotHasKey('requireInteraction', $proche);
    }

    // Le logo NSIA figure en tête de chaque e-mail de notification.
    public function test_l_e_mail_de_notification_porte_le_logo_nsia(): void
    {
        $html = (string) (new CourrierNotification($this->courrier(), 'affectation'))->toMail(User::factory()->create())->render();

        $this->assertStringContainsString('images/nsia-logo-hd.png', $html);
        $this->assertStringContainsString('alt="NSIA Assurances"', $html);
    }
}
