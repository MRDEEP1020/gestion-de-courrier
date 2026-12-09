<?php

namespace Tests\Feature;

use App\Models\Courrier;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// Demande du 2026-11-26 (« la même police dans l'application aussi, partout ») : Kumbh Sans dans les pages, les PDF,
// les e-mails et le filigrane de l'aperçu sécurisé ; plus de police à chasse fixe ni de DejaVu Sans à la place.
class PoliceUniqueTest extends TestCase
{
    use RefreshDatabase;

    private function courrier(): Courrier
    {
        return Courrier::create([
            'numero_reference' => 'GEC-2026-070', 'sens' => 'entrant', 'date_mouvement' => now(),
            'objet' => 'Offre de services', 'type_document' => 'Lettre', 'mode_reception' => 'email', 'confidentialite' => 2,
        ]);
    }

    // Polices réellement intégrées dans un PDF produit par dompdf.
    private function policesDuPdf(string $html): array
    {
        preg_match_all('#/BaseFont\s*/([A-Za-z0-9+\-_]+)#', Pdf::loadHTML($html)->output(), $m);

        return array_values(array_unique($m[1]));
    }

    public function test_les_pdf_sont_en_kumbh_sans(): void
    {
        $courrier = $this->courrier();
        $auteur = \App\Models\User::factory()->create();

        $documents = [
            'bordereau' => view('pdf.bordereau', ['courrier' => $courrier->load('service')])->render(),
            'accusé de réception' => view('pdf.accuse-reception', ['courrier' => $courrier, 'auteur' => $auteur])->render(),
            'rapport' => view('pdf.rapport-liste', [
                'entete' => ['titre' => 'Liste', 'le' => 'x', 'par' => 'x', 'periode' => 'x', 'service' => 'x', 'filtres' => ''],
                'totaux' => [], 'colonnes' => ['Référence', 'Objet'], 'lignes' => [['GEC-2026-070', 'Offre de services']],
                'tronque' => false, 'limite' => 0,
            ])->render(),
        ];

        foreach ($documents as $nom => $html) {
            $polices = $this->policesDuPdf($html);
            $this->assertContains('KumbhSans-Regular', $polices, "Kumbh Sans absente du {$nom} : ".implode(', ', $polices));
            $this->assertContains('KumbhSans-Bold', $polices, "Kumbh Sans gras absente du {$nom}");
        }
    }

    public function test_les_fichiers_de_police_et_le_theme_sont_en_place(): void
    {
        $this->assertFileExists(resource_path('fonts/kumbh-sans/KumbhSans-Regular.ttf'));
        $this->assertFileExists(resource_path('fonts/kumbh-sans/KumbhSans-Bold.ttf'));

        // Application en Arial Nova (2026-12-08), Arial en repli ; références, chronomètre, texte OCR, <pre> et <code> aussi.
        $css = file_get_contents(resource_path('css/app.css'));
        $this->assertMatchesRegularExpression("#--font-sans:\s*'Arial Nova', Arial#", $css);
        $this->assertMatchesRegularExpression("#--font-mono:\s*'Arial Nova', Arial#", $css);

        // Aucun modèle PDF ne garde DejaVu Sans en police principale.
        foreach (glob(resource_path('views/pdf/*.blade.php')) as $fichier) {
            $this->assertDoesNotMatchRegularExpression('#font-family:\s*DejaVu Sans#', file_get_contents($fichier), basename($fichier));
        }
    }
}
