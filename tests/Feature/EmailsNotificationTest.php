<?php

namespace Tests\Feature;

use App\Models\Courrier;
use App\Models\DossierClassement;
use App\Models\OrganizationUnit;
use App\Models\User;
use App\Notifications\CompteUtilisateurNotification;
use App\Notifications\CourrierEnRetardNotification;
use App\Notifications\CourrierNotification;
use App\Notifications\DossierPartageNotification;
use App\Notifications\OrganisationRattachementNotification;
use App\Notifications\ReinitialisationMotDePasseNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\Queue;
use ReflectionClassConstant;
use Tests\TestCase;

// Vérification du 2026-11-25 (« check if the emails sends all those mails ») : CHAQUE e-mail que GEC peut envoyer
// se construit sans erreur, en français, avec le logo NSIA, la salutation, et un bouton (lien sans mot de passe
// pour les notifications, lien de réinitialisation pour le mot de passe).
class EmailsNotificationTest extends TestCase
{
    use RefreshDatabase;

    private function verifier(MailMessage $message, string $libelleBouton, string $debutLien): void
    {
        $html = (string) $message->render();

        $this->assertStringStartsWith('[GEC] ', $message->subject);
        $this->assertStringContainsString('Bonjour Responsable DI,', $html);
        $this->assertStringContainsString('images/nsia-logo-hd.png', $html);
        $this->assertStringContainsString('Cordialement,', $html);
        $this->assertSame($libelleBouton, $message->actionText);
        $this->assertStringContainsString($debutLien, $message->actionUrl);

        foreach (['Hello', 'Regards', 'Whoops', 'trouble clicking', 'Reset Password'] as $anglais) {
            $this->assertStringNotContainsString($anglais, $html, "Texte anglais « {$anglais} » dans : {$message->subject}");
        }
    }

    private function destinataire(): User
    {
        return User::factory()->create(['name' => 'Responsable DI']);
    }

    private function courrier(int $confidentialite = 1): Courrier
    {
        return Courrier::create([
            'numero_reference' => 'GEC-2026-060', 'sens' => 'entrant', 'date_mouvement' => now(),
            'objet' => 'Offre de services', 'type_document' => 'Lettre', 'mode_reception' => 'email',
            'confidentialite' => $confidentialite,
        ]);
    }

    public function test_chaque_e_mail_d_evenement_de_courrier(): void
    {
        $user = $this->destinataire();
        $courrier = $this->courrier();
        $auteur = User::factory()->create(['name' => 'Agent Test']);
        $actions = array_keys((new ReflectionClassConstant(CourrierNotification::class, 'LIBELLES'))->getValue());

        $this->assertCount(22, $actions, 'Nouvel événement de courrier : vérifier son e-mail ici.');

        $boutons = (new ReflectionClassConstant(CourrierNotification::class, 'BOUTONS'))->getValue();
        $onglets = (new ReflectionClassConstant(CourrierNotification::class, 'ONGLETS'))->getValue();

        foreach ($actions as $action) {
            $message = (new CourrierNotification($courrier, $action, 'Merci de compléter', $auteur))->toMail($user);

            $this->verifier($message, $boutons[$action] ?? 'Ouvrir le courrier', $action === 'reaffectation_ancien' ? url('/') : '/acces/'.$user->id);
            $this->assertStringContainsString('GEC-2026-060', $message->subject, "Référence absente de l'objet pour « {$action} »");
            // Fiche de détails (2026-11-26) : la référence et l'objet sont dans un tableau, plus dans une phrase.
            $html = (string) $message->render();
            $this->assertStringContainsString('class="details', $html);
            $this->assertMatchesRegularExpression('#Objet</td>\s*<td[^>]*>Offre de services</td>#', $html);

            // Demandes du 2026-11-25 : chaque bouton mène à la page où la personne doit aller, en accès limité
            // à ce seul courrier quand elle n'est pas connectée (jamais le compte complet).
            if ($action === 'reaffectation_ancien') {
                $this->assertStringNotContainsString('/acces/', $message->actionUrl, 'Courrier retiré : lien simple vers sa liste.');
            } else {
                $this->assertStringContainsString("/acces/{$user->id}/{$courrier->id}", $message->actionUrl, "Mauvais courrier pour « {$action} »");
                isset($onglets[$action])
                    ? $this->assertStringContainsString('onglet='.$onglets[$action], $message->actionUrl, "Mauvais onglet pour « {$action} »")
                    : $this->assertStringNotContainsString('onglet=', $message->actionUrl, "Onglet inattendu pour « {$action} »");
            }
        }
    }

    // La cloche et le push mènent à la même page que le bouton de l'e-mail.
    public function test_la_cloche_mene_a_la_meme_page_que_l_e_mail(): void
    {
        $user = $this->destinataire();
        $courrier = $this->courrier();

        $this->assertStringEndsWith('/courriers/'.$courrier->id.'?onglet=commentaires',
            (new CourrierNotification($courrier, 'commentaire', 'Texte'))->toDatabase($user)['lien']);
        $this->assertStringEndsWith('/courriers/'.$courrier->id.'?onglet=circuit',
            (new CourrierNotification($courrier, 'transfert_accepte'))->toDatabase($user)['lien']);
        $this->assertStringEndsWith('/courriers/'.$courrier->id,
            (new CourrierNotification($courrier, 'transfert'))->toDatabase($user)['lien']);
    }

    public function test_l_objet_d_un_courrier_confidentiel_n_est_jamais_dans_l_e_mail(): void
    {
        $html = (string) (new CourrierNotification($this->courrier(3), 'transfert'))->toMail($this->destinataire())->render();

        // Ni dans le message, ni dans la fiche de détails, ni dans la phrase d'aperçu cachée.
        $this->assertStringNotContainsString('Offre de services', $html);
        $this->assertStringContainsString('Courrier confidentiel', $html);
    }

    // Demande du 2026-11-26 (« améliorer le message, le design et la police ») : e-mail aux couleurs de NSIA, avec une
    // étiquette, une phrase d'aperçu pour la liste d'Outlook, la police de GEC et un repli Segoe UI pour Outlook Windows.
    public function test_l_e_mail_a_le_design_nsia_et_une_phrase_d_apercu(): void
    {
        $html = (string) (new CourrierNotification($this->courrier(), 'transfert', 'Merci de compléter'))->toMail($this->destinataire())->render();

        $this->assertStringContainsString('Courrier à accepter', $html);                       // étiquette
        $this->assertStringContainsString('class="apercu"', $html);                            // phrase d'aperçu cachée
        $this->assertMatchesRegularExpression('#class="apercu"[^>]*>Un courrier a été transféré#u', $html);
        $this->assertStringContainsString("font-family: 'Kumbh Sans', 'Segoe UI'", $html);   // police inlinée
        $this->assertStringContainsString('<!--[if mso]>', $html);                             // repli Outlook Windows
        $this->assertStringContainsString('background-color: #15296B', $html);                 // bleu marine NSIA
        $this->assertStringContainsString('L\'équipe GEC', $html);
        $this->assertStringContainsString('Merci de ne pas répondre', $html);
        $this->assertStringNotContainsString('All rights reserved', $html);
    }

    // Envoi réel (transport « array ») : le logo est joint une seule fois, et la version texte ne contient aucune balise HTML.
    public function test_l_e_mail_envoye_joint_le_logo_une_fois_et_a_une_version_texte_propre(): void
    {
        $user = $this->destinataire();
        $user->notifyNow(new CourrierNotification($this->courrier(), 'affectation', 'Urgent'), ['mail']);

        $envoye = app('mailer')->getSymfonyTransport()->messages()->last()->getOriginalMessage();

        $this->assertCount(1, $envoye->getAttachments(), 'Le logo doit être joint une seule fois.');
        $this->assertStringContainsString('src="cid:', $envoye->getHtmlBody());
        $texte = $envoye->getTextBody();
        $this->assertStringNotContainsString('<img', $texte);
        $this->assertStringNotContainsString('<table', $texte);
        $this->assertStringContainsString('Référence : GEC-2026-060', $texte);
        $this->assertStringContainsString('Objet : Offre de services', $texte);
    }

    public function test_chaque_alerte_de_delai(): void
    {
        $user = $this->destinataire();
        $courrier = $this->courrier();

        $sujets = [];
        foreach ([[false, false], [true, false], [true, true]] as [$enRetard, $escalade]) {
            $message = (new CourrierEnRetardNotification($courrier, $enRetard, $escalade))->toMail($user);
            $this->verifier($message, 'Ouvrir le courrier', '/acces/'.$user->id);
            $sujets[] = $message->subject;
        }

        $this->assertSame([
            '[GEC] Courrier bientôt en retard : GEC-2026-060',
            '[GEC] Courrier en retard : GEC-2026-060',
            '[GEC] Escalade - courrier toujours en retard : GEC-2026-060',
        ], $sujets);
    }

    public function test_chaque_e_mail_de_compte_de_dossier_et_d_organisation(): void
    {
        $user = $this->destinataire();
        $dossier = new DossierClassement(['nom' => 'Contrats']);
        $dossier->id = 4;
        $unite = new OrganizationUnit(['name' => 'Département Informatique']);
        $unite->id = 9;

        // Hors courrier : lien simple, la connexion habituelle est demandée (pas d'accès sans mot de passe).
        foreach (['active', 'modifie'] as $action) {
            $message = (new CompteUtilisateurNotification($action))->toMail($user);
            $this->verifier($message, 'Voir mon compte', route('profile.edit'));
            $this->assertStringNotContainsString('/acces/', $message->actionUrl);
        }

        // Compte désactivé : pas de bouton (la personne ne peut plus se connecter), mais une explication.
        $desactive = (new CompteUtilisateurNotification('desactive'))->toMail($user);
        $this->assertNull($desactive->actionText);
        $this->assertStringContainsString('contactez l\'administrateur', (string) $desactive->render());

        // Sans le droit d'ouvrir ces pages : le tableau de bord, jamais une page refusée.
        foreach (['partage', 'revoque'] as $action) {
            $this->verifier((new DossierPartageNotification($dossier, $action))->toMail($user), 'Ouvrir GEC', route('dashboard'));
        }
        foreach (['rattache', 'responsable'] as $action) {
            $this->verifier((new OrganisationRattachementNotification($unite, $action))->toMail($user), 'Ouvrir GEC', route('dashboard'));
        }

        // Avec le droit : le dossier partagé, la liste des dossiers après un retrait, l'unité dans l'organigramme.
        $admin = User::factory()->create(['name' => 'Responsable DI', 'profil_id' => \App\Models\Profil::firstOrCreate(['nom' => 'Administrateur'])->id]);
        $this->verifier((new DossierPartageNotification($dossier, 'partage'))->toMail($admin), 'Voir le dossier', route('dossiers-classement.index', ['noeud' => 4]));
        $this->verifier((new DossierPartageNotification($dossier, 'revoque'))->toMail($admin), 'Voir mes dossiers', route('dossiers-classement.index'));
        $this->verifier((new OrganisationRattachementNotification($unite, 'responsable'))->toMail($admin), 'Voir l\'organisation', route('admin.organisation', ['noeudId' => 9]));
    }

    // Demande du 2026-11-25 (« réduire le temps d'envoi ») : les notifications passent par la file « notifications »,
    // traitée en premier par le worker, jamais derrière un OCR ou une conversion PDF/A sur la file « default ».
    public function test_les_notifications_passent_par_la_file_prioritaire(): void
    {
        Queue::fake();
        $user = $this->destinataire();

        $user->notify(new CourrierNotification($this->courrier(), 'transfert'));
        $user->sendPasswordResetNotification('jeton-exemple');

        Queue::assertPushedOn('notifications', SendQueuedNotifications::class);
        Queue::assertNotPushed(SendQueuedNotifications::class, fn ($job, $file) => $file !== 'notifications');
        // E-mail, cloche et diffusion en direct : les trois canaux sont sur la file prioritaire.
        $canaux = collect(Queue::pushed(SendQueuedNotifications::class))->flatMap(fn ($job) => $job->channels)->unique()->sort()->values()->all();
        $this->assertSame(['broadcast', 'database', 'mail'], $canaux);
    }

    public function test_l_e_mail_de_reinitialisation_du_mot_de_passe_est_en_francais(): void
    {
        $message = (new ReinitialisationMotDePasseNotification('jeton-exemple'))->toMail($this->destinataire());

        $this->verifier($message, 'Choisir un nouveau mot de passe', '/reset-password/jeton-exemple');
        $this->assertSame('[GEC] Réinitialisation de votre mot de passe', $message->subject);
        $this->assertStringContainsString('Ce lien est valable 60 minutes', (string) $message->render());
    }
}
