<?php

namespace Tests\Feature;

use App\Models\Profil;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// Page d'essai de l'OCR dans le navigateur : réservée à l'administration, avec le moteur et le français hébergés par GEC.
class OcrNavigateurTest extends TestCase
{
    use RefreshDatabase;

    public function test_la_page_d_essai_est_reservee_a_l_administration(): void
    {
        $this->seed(\Database\Seeders\PrivilegeSeeder::class);

        $simple = User::factory()->create(['profil_id' => Profil::firstOrCreate(['nom' => 'Agent'])->id]);
        $this->actingAs($simple)->get(route('admin.ocr-navigateur'))->assertForbidden();

        $admin = User::factory()->create(['profil_id' => Profil::firstOrCreate(['nom' => 'Administrateur'])->id]);
        $this->actingAs($admin)->get(route('admin.ocr-navigateur'))->assertOk()->assertSee('ocrEssai()', false);
    }

    public function test_le_moteur_et_les_langues_sont_hebergees_par_gec(): void
    {
        foreach (['worker.min.js', 'core/tesseract-core-simd-lstm.wasm.js', 'lang/fra.traineddata', 'lang/eng.traineddata'] as $fichier) {
            $this->assertFileExists(public_path('ocr/'.$fichier), "Fichier OCR manquant : {$fichier}");
        }
    }
}
