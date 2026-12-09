<?php

namespace Tests\Feature;

use App\Models\Courrier;
use App\Models\CourrierHistorique;
use App\Models\DossierClassement;
use App\Models\PieceJointe;
use App\Models\Profil;
use App\Models\User;
use Database\Seeders\PrivilegeSeeder;
use Database\Seeders\ProfilSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

// Demande du 2026-12-02 : les dossiers d'une personne et les fichiers qu'elle ajoute se retrouvent sur son ordinateur,
// sans lui ouvrir ceux des autres ; documents gardés sur le disque du serveur (sans S3), toujours chiffrés.
class CopiePosteTest extends TestCase
{
    use RefreshDatabase;

    private function personne(string $profil = 'Administrateur'): User
    {
        $this->seed([ProfilSeeder::class, PrivilegeSeeder::class]);

        return User::factory()->create(['profil_id' => Profil::where('nom', $profil)->value('id'), 'niveau_confidentialite' => 5]);
    }

    private function courrier(User $auteur, array $champs = []): Courrier
    {
        $courrier = Courrier::create(array_merge([
            'numero_reference' => 'GEC-2026-500', 'sens' => 'entrant', 'date_mouvement' => now(), 'objet' => 'Offre',
            'type_document' => 'Lettre', 'mode_reception' => 'email', 'confidentialite' => 1, 'fichier_path' => 'courriers/2026/x/GEC-2026-500.pdf',
        ], $champs));
        CourrierHistorique::create(['courrier_id' => $courrier->id, 'auteur_id' => $auteur->id, 'action' => 'creation']);
        Storage::disk('s3')->put($courrier->fichier_path, 'contenu du document');

        return $courrier;
    }

    public function test_la_liste_contient_ses_dossiers_et_les_fichiers_qu_elle_a_ajoutes(): void
    {
        Storage::fake('s3');
        $moi = $this->personne();
        $parent = DossierClassement::create(['nom' => 'Sinistres', 'cree_par_id' => $moi->id]);
        $vide = DossierClassement::create(['nom' => '2026', 'parent_id' => $parent->id, 'cree_par_id' => $moi->id]);
        $courrier = $this->courrier($moi, ['dossier_classement_id' => $parent->id]);

        $this->actingAs($moi);
        $piece = PieceJointe::create(['courrier_id' => $courrier->id, 'fichier_path' => 'courriers/2026/x/y/abc.png', 'nom_original' => 'photo.png', 'type_mime' => 'image/png', 'taille' => 3]);

        $liste = $this->getJson(route('copie-poste.manifeste'))->assertOk()->json();

        $this->assertContains('Dossiers/Sinistres', $liste['dossiers']);
        $this->assertContains('Dossiers/Sinistres/2026', $liste['dossiers']);
        $this->assertSame($moi->id, $piece->ajoute_par_id);
        $this->assertEqualsCanonicalizing(
            ['Dossiers/Sinistres/GEC-2026-500.pdf', "Dossiers/Sinistres/GEC-2026-500 - annexe {$piece->id} - photo.png"],
            array_column($liste['fichiers'], 'chemin'),
        );

        $reponse = $this->get(route('copie-poste.fichier', ['type' => 'courrier', 'id' => $courrier->id]))->assertOk();
        $this->assertSame('contenu du document', $reponse->streamedContent());
        $this->assertDatabaseHas('courrier_consultations', ['courrier_id' => $courrier->id, 'user_id' => $moi->id, 'action' => 'copie_poste']);
    }

    public function test_personne_ne_recoit_le_fichier_d_un_autre_meme_administrateur(): void
    {
        Storage::fake('s3');
        $auteur = $this->personne();
        $courrier = $this->courrier($auteur);
        $this->actingAs($auteur);
        $piece = PieceJointe::create(['courrier_id' => $courrier->id, 'fichier_path' => $courrier->fichier_path, 'nom_original' => 'a.pdf', 'type_mime' => 'application/pdf', 'taille' => 3]);

        $autre = User::factory()->create(['profil_id' => $auteur->profil_id, 'niveau_confidentialite' => 5]);
        $this->actingAs($autre);

        $this->assertSame([], $this->getJson(route('copie-poste.manifeste'))->json('fichiers'));
        $this->get(route('copie-poste.fichier', ['type' => 'courrier', 'id' => $courrier->id]))->assertNotFound();
        $this->get(route('copie-poste.fichier', ['type' => 'piece', 'id' => $piece->id]))->assertNotFound();

        // Une nouvelle numérisation par un autre fait passer le document principal à ce dernier.
        CourrierHistorique::create(['courrier_id' => $courrier->id, 'auteur_id' => $autre->id, 'action' => 'numerisation']);
        $this->get(route('copie-poste.fichier', ['type' => 'courrier', 'id' => $courrier->id]))->assertOk();
        $this->actingAs($auteur)->get(route('copie-poste.fichier', ['type' => 'courrier', 'id' => $courrier->id]))->assertNotFound();
    }

    public function test_un_visiteur_ou_une_copie_desactivee_n_obtient_rien(): void
    {
        $this->get(route('copie-poste.manifeste'))->assertRedirect();

        config(['services.copie_poste.active' => false]);
        $this->actingAs($this->personne())->get(route('copie-poste.manifeste'))->assertNotFound();
    }

    public function test_les_documents_peuvent_rester_chiffres_sur_le_disque_du_serveur(): void
    {
        $racine = storage_path('framework/testing/stockage-local');
        config(['filesystems.disks.essai' => ['driver' => 'local-chiffre', 'racine' => $racine, 'bucket' => 'principal']]);
        $disque = Storage::disk('essai');

        $disque->put('courriers/2026/a.pdf', 'texte confidentiel');

        $this->assertSame('texte confidentiel', $disque->get('courriers/2026/a.pdf'));
        $this->assertStringNotContainsString('confidentiel', file_get_contents($racine.'/principal/courriers/2026/a.pdf'));
        $this->assertSame(strlen('texte confidentiel'), $disque->size('courriers/2026/a.pdf'));
        $this->assertSame('application/pdf', $disque->mimeType('courriers/2026/a.pdf'));

        $disque->move('courriers/2026/a.pdf', 'courriers/2027/a.pdf');
        $this->assertSame(['courriers/2027/a.pdf'], $disque->allFiles());

        $disque->deleteDirectory('courriers');
    }
}
