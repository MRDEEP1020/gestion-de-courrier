<?php

namespace App\Jobs;

use App\Events\OcrTermine;
use App\Models\Courrier;
use App\Models\CourrierHistorique;
use App\Models\Parametre;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use thiagoalessio\TesseractOCR\Command as TesseractCommand;
use thiagoalessio\TesseractOCR\FriendlyErrors as TesseractFriendlyErrors;
use thiagoalessio\TesseractOCR\Process as TesseractProcess;
use thiagoalessio\TesseractOCR\TesseractOCR;
use thiagoalessio\TesseractOCR\UnsuccessfulCommandException;
use Throwable;

class ProcessDocumentOcr implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    // Donne un délai explicite et long, car le rendu à 600 dpi et le double passage dépassent le délai par défaut du worker.
    public int $timeout = 300;

    // Marque le résultat en échec de qualité sous ces seuils de confiance, réglables depuis les paramètres.
    public static function longueurMinimaleTexte(): int
    {
        return Parametre::actuel()->ocr_longueur_minimale_texte;
    }

    public static function confianceMinimale(): int
    {
        return Parametre::actuel()->ocr_confiance_minimale;
    }

    // Abandonne sans échec si le courrier n'existe plus (ex. tâche relancée après sa suppression).
    public $deleteWhenMissingModels = true;

    public function __construct(public Courrier $courrier) {}

    public function handle(): void
    {
        $this->courrier->update(['ocr_statut' => 'en_cours']);

        $extension = strtolower(pathinfo($this->courrier->fichier_path, PATHINFO_EXTENSION) ?: 'pdf');
        $fichierTemporaire = tempnam(sys_get_temp_dir(), 'gec_ocr_').'.'.$extension;

        try {
            file_put_contents($fichierTemporaire, Storage::disk('s3')->get($this->courrier->fichier_path));

            self::corrigerOrientation($fichierTemporaire, $extension);

            [$texte, $confiance] = self::ocrFichier($fichierTemporaire, $extension);

            $lisible = mb_strlen($texte) >= self::longueurMinimaleTexte()
                && $confiance !== null
                && $confiance >= self::confianceMinimale();

            $this->courrier->update([
                'texte_ocr' => $texte !== '' ? $texte : null,
                'ocr_statut' => $lisible ? 'reussi' : 'echec_qualite',
                'ocr_confiance' => $confiance,
                'ocr_traite_le' => now(),
                // Tente d'extraire le numéro du tampon, à titre indicatif, même si le reste du texte est de mauvaise qualité.
                'numero_tampon_detecte' => self::extraireNumeroTampon($texte),
            ]);

            // Trace le résultat du traitement dans l'historique.
            CourrierHistorique::create([
                'courrier_id' => $this->courrier->id,
                'auteur_id' => null,
                'action' => $lisible ? 'ocr_reussi' : 'ocr_qualite_insuffisante',
                'commentaire' => $lisible
                    ? "Confiance moyenne : {$confiance} %."
                    : self::motifQualite($texte, $confiance),
            ]);

            $this->notifier($lisible ? 'reussi' : 'echec_qualite', $confiance);

            // Relance le classement sur le texte complet, plus précis que sur l'objet et l'expéditeur seuls.
            if ($lisible) {
                IndexCourrierJob::dispatch($this->courrier)->onQueue('indexation');
            }
        } finally {
            if (file_exists($fichierTemporaire)) {
                unlink($fichierTemporaire);
            }
        }
    }

    // Journalise l'échec en détail et laisse une explication lisible dans l'historique.
    public function failed(?Throwable $exception): void
    {
        Log::error('Échec du traitement OCR', [
            'courrier_id' => $this->courrier->id,
            'numero_reference' => $this->courrier->numero_reference,
            'erreur' => $exception?->getMessage(),
        ]);

        $this->courrier->update(['ocr_statut' => 'echec']);

        CourrierHistorique::create([
            'courrier_id' => $this->courrier->id,
            'auteur_id' => null,
            'action' => 'ocr_echec',
            'commentaire' => self::messageLisible($exception),
        ]);

        $this->notifier('echec');
    }

    public function backoff(): array
    {
        return [10, 30, 60];
    }

    // Diffuse la fin du job en temps réel, sans faire échouer un OCR réussi si le serveur est arrêté.
    private function notifier(string $statut, ?int $confiance = null): void
    {
        try {
            OcrTermine::dispatch($this->courrier->id, $statut, $confiance);
        } catch (Throwable $e) {
            report($e);
        }
    }

    // Lit un fichier par OCR : un PDF est converti page par page en images, puis le texte est concaténé et la confiance moyennée.
    // @return array{0: string, 1: ?int} [texte, confiance moyenne]
    public static function ocrFichier(string $chemin, string $extension): array
    {
        self::augmenterLimiteMemoireSiNecessaire();

        $pagesGenerees = $extension === 'pdf' ? self::convertirPdfEnImages($chemin) : [];
        $fichiers = $pagesGenerees ?: [$chemin];
        $fichiersInverses = [];

        try {
            foreach ($fichiers as $i => $fichierPage) {
                $fichiersInverses[$i] = self::inverserImage($fichierPage);
            }

            $textes = [];
            $confiances = [];

            foreach (self::ocrToutesPagesEnParallele($fichiers, $fichiersInverses) as [$textePage, $confiancePage, $texteBanniere]) {
                if ($texteBanniere !== null) {
                    $textePage = trim($textePage."\n\n".$texteBanniere);
                }

                if ($textePage !== '') {
                    $textes[] = $textePage;
                }

                if ($confiancePage !== null) {
                    $confiances[] = $confiancePage;
                }
            }

            return [
                trim(implode("\n\n", $textes)),
                $confiances === [] ? null : (int) round(array_sum($confiances) / count($confiances)),
            ];
        } finally {
            foreach ($pagesGenerees as $page) {
                if (file_exists($page)) {
                    unlink($page);
                }
            }

            foreach ($fichiersInverses as $fichierInverse) {
                if ($fichierInverse !== null && file_exists($fichierInverse)) {
                    unlink($fichierInverse);
                }
            }
        }
    }

    // Relève la limite de mémoire du processus courant, sans jamais baisser une limite plus généreuse.
    private static function augmenterLimiteMemoireSiNecessaire(): void
    {
        $limiteActuelle = ini_get('memory_limit');

        if ($limiteActuelle === '-1' || ! preg_match('/^(\d+)([KMG]?)$/i', trim($limiteActuelle), $correspondance)) {
            return;
        }

        $multiplicateurs = ['' => 1, 'K' => 1024, 'M' => 1024 ** 2, 'G' => 1024 ** 3];
        $octetsActuels = (int) $correspondance[1] * $multiplicateurs[strtoupper($correspondance[2])];
        $octetsCibles = 512 * 1024 * 1024;

        if ($octetsActuels < $octetsCibles) {
            ini_set('memory_limit', '512M');
        }
    }

    // Convertit un PDF en une image par page à 600 dpi, pour que Tesseract lise les lignes de texte fines.
    private static function convertirPdfEnImages(string $cheminPdf): array
    {
        $binaire = config('services.ghostscript.binary');

        if (blank($binaire)) {
            return [];
        }

        $prefixe = tempnam(sys_get_temp_dir(), 'gec_pdf_page_');
        unlink($prefixe); // Supprime le fichier vide créé par tempnam(), seul le nom sert de préfixe unique.
        $motif = $prefixe.'-%d.png';

        try {
            $resultat = Process::timeout(120)->run([
                $binaire, '-dNOPAUSE', '-dBATCH', '-dSAFER',
                '-sDEVICE=png16m', '-r600',
                '-o', $motif,
                $cheminPdf,
            ]);
        } catch (Throwable $e) {
            report($e);

            return [];
        }

        if ($resultat->failed()) {
            Log::warning('Conversion PDF→image (Ghostscript) échouée', ['erreur' => $resultat->errorOutput()]);

            return [];
        }

        $pages = glob($prefixe.'-*.png') ?: [];
        sort($pages, SORT_NATURAL);

        return $pages;
    }

    // Lit une copie de la page aux couleurs inversées, pour récupérer le texte clair sur fond sombre, en lançant toutes les pages et passes en parallèle.
    // @param  array<int, string>  $fichiers  pages PNG (une par page du PDF, ou le fichier original pour une image seule)
    // @param  array<int, ?string>  $fichiersInverses  même index que $fichiers, null si l'inversion a échoué pour cette page
    // @return array<int, array{0: string, 1: ?int, 2: ?string}> une entrée par page, même ordre/index que $fichiers — [texte normal, confiance normale, texte bannière ou null]
    private static function ocrToutesPagesEnParallele(array $fichiers, array $fichiersInverses): array
    {
        $ocrNormaux = [];
        $ocrInverses = [];
        $processusNormaux = [];
        $processusInverses = [];

        foreach ($fichiers as $i => $fichierPage) {
            $ocrNormaux[$i] = self::construireTesseract($fichierPage);
        }

        // Vérifie une seule fois l'exécutable, commun à toutes les pages.
        TesseractFriendlyErrors::checkTesseractPresence($ocrNormaux[array_key_first($ocrNormaux)]->command->executable);

        try {
            // Démarre tous les processus avant d'attendre le premier, pour qu'ils tournent en parallèle.
            foreach ($fichiers as $i => $fichierPage) {
                TesseractFriendlyErrors::checkImagePath($ocrNormaux[$i]->command->image);
                $processusNormaux[$i] = new TesseractProcess((string) $ocrNormaux[$i]->command);

                if ($fichiersInverses[$i] !== null) {
                    $ocrInverses[$i] = self::construireTesseract($fichiersInverses[$i]);
                    $processusInverses[$i] = new TesseractProcess((string) $ocrInverses[$i]->command);
                }
            }

            $resultats = [];

            foreach ($fichiers as $i => $fichierPage) {
                $sortieNormale = $processusNormaux[$i]->wait();
                $sortieInverse = ($processusInverses[$i] ?? null)?->wait();

                try {
                    TesseractFriendlyErrors::checkCommandExecution($ocrNormaux[$i]->command, $sortieNormale['out'], $sortieNormale['err']);
                    $tsvNormal = file_get_contents($ocrNormaux[$i]->command->getOutputFile());
                } catch (UnsuccessfulCommandException $e) {
                    // Passe à la page suivante quand Tesseract n'a rien lu, ce qui n'est pas une panne.
                    if (! self::estUneAbsenceDeTexte($e)) {
                        throw $e;
                    }

                    $tsvNormal = '';
                }

                [$textePage, $confiancePage] = self::extraireTexteEtConfiance($tsvNormal);

                $texteBanniere = null;

                if (isset($ocrInverses[$i])) {
                    try {
                        TesseractFriendlyErrors::checkCommandExecution($ocrInverses[$i]->command, $sortieInverse['out'], $sortieInverse['err']);
                        $tsvInverse = file_get_contents($ocrInverses[$i]->command->getOutputFile());

                        [$texte] = self::extraireTexteEtConfiance($tsvInverse, seuilConfianceMot: 70);

                        $texteBanniere = $texte === '' ? null : $texte;
                    } catch (Throwable) {
                        // Ignore l'échec de la passe inversée, qui ne fait que perdre un fragment de bandeau.
                    }
                }

                $resultats[$i] = [$textePage, $confiancePage, $texteBanniere];
            }

            return $resultats;
        } finally {
            foreach ($ocrNormaux as $ocr) {
                self::nettoyerSortieTesseract($ocr->command);
            }

            foreach ($ocrInverses as $ocr) {
                self::nettoyerSortieTesseract($ocr->command);
            }
        }
    }

    // Regroupe les réglages communs à la passe normale et à la passe inversée.
    private static function construireTesseract(string $fichier): TesseractOCR
    {
        $ocr = (new TesseractOCR($fichier))
            ->executable(config('services.tesseract.binary'))
            ->lang('fra', 'eng')
            ->psm(1)
            ->configFile('tsv');

        if ($tessdata = config('services.tesseract.tessdata')) {
            $ocr->tessdataDir($tessdata);
        }

        return $ocr;
    }

    // Supprime le fichier de sortie généré par Tesseract.
    private static function nettoyerSortieTesseract(TesseractCommand $command): void
    {
        foreach ([$command->getOutputFile(false), $command->getOutputFile(true)] as $chemin) {
            if (file_exists($chemin)) {
                unlink($chemin);
            }
        }
    }

    // Inverse les couleurs d'une image PNG ou JPEG avec GD, ou renvoie rien si c'est impossible.
    private static function inverserImage(string $chemin): ?string
    {
        if (! function_exists('imagefilter')) {
            return null;
        }

        $extension = strtolower(pathinfo($chemin, PATHINFO_EXTENSION));

        $image = match ($extension) {
            'png' => function_exists('imagecreatefrompng') ? @imagecreatefrompng($chemin) : false,
            'jpg', 'jpeg' => function_exists('imagecreatefromjpeg') ? @imagecreatefromjpeg($chemin) : false,
            default => false,
        };

        if ($image === false) {
            return null;
        }

        imagefilter($image, IMG_FILTER_NEGATE);

        $prefixe = tempnam(sys_get_temp_dir(), 'gec_ocr_inverse_');
        unlink($prefixe);
        $cheminInverse = $prefixe.'.png';

        // Compresse au niveau 3, le meilleur compromis mesuré entre taille et vitesse, sans perte.
        imagepng($image, $cheminInverse, 3);
        imagedestroy($image);

        return $cheminInverse;
    }

    // Reconstruit le texte et la confiance moyenne depuis la sortie de Tesseract, en ignorant les mots sous le seuil de confiance.
    public static function extraireTexteEtConfiance(string $tsv, float $seuilConfianceMot = 0): array
    {
        $texte = '';
        $confiances = [];
        $derniereLigne = null;
        $dernierParagraphe = null;

        foreach (preg_split('/\r\n|\r|\n/', $tsv) as $ligne) {
            $colonnes = explode("\t", $ligne);

            if (count($colonnes) < 12 || $colonnes[0] !== '5') {
                continue;
            }

            $mot = trim($colonnes[11]);
            $confiance = (float) $colonnes[10];

            if ($mot === '' || $confiance < 0 || $confiance < $seuilConfianceMot) {
                continue;
            }

            $paragraphe = "{$colonnes[1]}-{$colonnes[2]}-{$colonnes[3]}";
            $ligneCle = "{$paragraphe}-{$colonnes[4]}";

            if ($derniereLigne !== null && $ligneCle !== $derniereLigne) {
                $texte .= $paragraphe !== $dernierParagraphe ? "\n\n" : "\n";
            } elseif ($texte !== '') {
                $texte .= ' ';
            }

            $texte .= $mot;
            $confiances[] = $confiance;
            $derniereLigne = $ligneCle;
            $dernierParagraphe = $paragraphe;
        }

        return [
            trim($texte),
            $confiances === [] ? null : (int) round(array_sum($confiances) / count($confiances)),
        ];
    }

    // Corrige l'orientation des photos de téléphone d'après leurs métadonnées, sans rien changer en cas d'erreur.
    public static function corrigerOrientation(string $chemin, string $extension): void
    {
        if (! in_array($extension, ['jpg', 'jpeg'], true) || ! function_exists('exif_read_data')) {
            return;
        }

        try {
            $exif = @exif_read_data($chemin);
            $orientation = (int) ($exif['Orientation'] ?? 1);

            $angle = match ($orientation) {
                3 => 180,
                6 => -90,
                8 => 90,
                default => 0,
            };

            if ($angle === 0) {
                return;
            }

            $image = imagecreatefromjpeg($chemin);
            $tournee = imagerotate($image, $angle, 0);
            imagejpeg($tournee, $chemin, 92);
        } catch (Throwable $e) {
            report($e);
        }
    }

    // Reconnaît le cas où Tesseract a tourné sans rien lire.
    public static function estUneAbsenceDeTexte(Throwable $exception): bool
    {
        $message = $exception->getMessage();

        if (! str_contains($message, 'did not produce any output')) {
            return false;
        }

        // Traite l'absence du fichier de configuration comme une panne d'installation, pas comme un scan vide.
        foreach (['Pdf reading is not supported', 'not found', 'Error in pixRead', 'Error during processing', "Can't open", 'read_params_file'] as $panne) {
            if (str_contains($message, $panne)) {
                return false;
            }
        }

        return true;
    }

    // Tente d'extraire le numéro du tampon d'entrée de NSIA, sans jamais imposer de valeur.
    public static function extraireNumeroTampon(string $texte): ?string
    {
        if (preg_match(
            '/NSIA\s+ASSURANCES?\W{0,5}(\d{1,2})\s+([A-Za-zÉÛéû]{3,5})\W{0,3}(\d{2,4})\s+(\d{1,2}:\d{2}(?::\d{2})?)\s*-\s*(\d{3,10})/u',
            $texte,
            $correspondance,
        )) {
            return trim(preg_replace('/\s+/', ' ', $correspondance[0]));
        }

        return null;
    }

    // Extrait le champ « Objet » d'un courrier administratif, sinon tente le repli.
    public static function extraireObjet(?string $texte): ?string
    {
        if (blank($texte)) {
            return null;
        }

        if ($objet = self::extraireObjetDeLaMentionExplicite($texte)) {
            return $objet;
        }

        return self::objetPresDeLaFormuleDappel($texte);
    }

    // Accepte aussi « Concerne » et recolle la ligne suivante quand l'objet est coupé par la largeur de la page.
    private static function extraireObjetDeLaMentionExplicite(string $texte): ?string
    {
        $lignes = preg_split('/\r\n|\r|\n/', $texte);
        $motDeLiaisonEnFinDeLigne = '/\b(?:ou|et|de|du|des|la|le|les|un|une|à|a|en|avec|pour|sur|dans|par|ni|que|qui)\s*[,;]?$/iu';

        foreach ($lignes as $index => $ligne) {
            if (! preg_match('/\b(?:Objet|Concerne)\s*[:\-]\s*(.+)/iu', $ligne, $correspondance)) {
                continue;
            }

            $morceaux = [trim($correspondance[1])];

            for ($suivant = $index + 1; $suivant <= $index + 4 && $suivant < count($lignes); $suivant++) {
                $ligneSuivante = trim($lignes[$suivant]);

                if ($ligneSuivante === '') {
                    break;
                }

                $finitParUnMotDeLiaison = preg_match($motDeLiaisonEnFinDeLigne, end($morceaux)) === 1;
                $toutEnMajuscules = self::estEnMajusculesUniquement(end($morceaux)) && self::estEnMajusculesUniquement($ligneSuivante);

                if (! $finitParUnMotDeLiaison && ! $toutEnMajuscules) {
                    break;
                }

                $morceaux[] = $ligneSuivante;
            }

            $objet = trim(implode(' ', $morceaux));

            return $objet === '' ? null : mb_substr($objet, 0, 255);
        }

        return null;
    }

    // Teste une ligne entièrement en majuscules.
    private static function estEnMajusculesUniquement(string $ligne): bool
    {
        return preg_match('/\p{Lu}/u', $ligne) === 1 && preg_match('/\p{Ll}/u', $ligne) === 0;
    }

    // Cherche à défaut l'objet dans le paragraphe qui précède la formule d'appel.
    private static function objetPresDeLaFormuleDappel(string $texte): ?string
    {
        $lignes = preg_split('/\r\n|\r|\n/', $texte);

        foreach ($lignes as $index => $ligne) {
            if (! preg_match('/^\s*(?:Madame|Monsieur)\b.{0,60},\s*$/iu', $ligne)) {
                continue;
            }

            // Remonte sur tout le paragraphe qui précède la formule d'appel.
            $i = $index - 1;

            while ($i >= 0 && trim($lignes[$i]) === '') {
                $i--;
            }

            $paragraphePrecedent = [];

            while ($i >= 0 && trim($lignes[$i]) !== '') {
                array_unshift($paragraphePrecedent, trim($lignes[$i]));
                $i--;
            }

            foreach ($paragraphePrecedent as $position => $ligneDuParagraphe) {
                if (preg_match('/^([^\n:]{3,60}):\s*(.+)$/u', $ligneDuParagraphe, $correspondance)) {
                    // Recolle les lignes du même paragraphe, coupées par la largeur de la page.
                    $suite = array_slice($paragraphePrecedent, $position + 1);
                    $objet = trim(implode(' ', [$correspondance[2], ...$suite]));

                    return $objet === '' ? null : mb_substr($objet, 0, 255);
                }
            }

            // S'arrête là quand le paragraphe précédent ne contient rien d'utile.
            break;
        }

        return null;
    }

    // Extrait le destinataire, moins fiable que l'objet.
    public static function extraireDestinataire(?string $texte): ?string
    {
        if (blank($texte)) {
            return null;
        }

        // Cherche d'abord un marqueur explicite, jusqu'à la première virgule ou au premier point.
        if (preg_match('/(?:à|a)\s*l[\'’]attention\s+de\s*[:\-]?\s*([^,.\n]+)/iu', $texte, $correspondance)) {
            $destinataire = rtrim(trim($correspondance[1]), " \t,.;:");

            return $destinataire === '' ? null : mb_substr($destinataire, 0, 255);
        }

        // Reconnaît un « A » ou « À » isolé en tête du bloc d'adresse.
        if ($destinataire = self::destinataireApresMarqueurA($texte)) {
            return $destinataire;
        }

        // Se rabat sur une civilité suivie d'un titre, sans tenir compte de la casse.
        if (preg_match('/^\s*((?:Madame|Monsieur)\s+(?:Le|La|Les)\s+.{3,120})$/mui', $texte, $correspondance)) {
            $destinataire = rtrim(trim(preg_replace('/\s+/', ' ', $correspondance[1])), " \t,.;:");

            return $destinataire === '' ? null : mb_substr($destinataire, 0, 255);
        }

        return null;
    }

    // Capture le bloc d'adresse introduit par « A » ou « À » seul sur sa ligne, s'il commence par une civilité.
    private static function destinataireApresMarqueurA(string $texte): ?string
    {
        $lignes = preg_split('/\r\n|\r|\n/', $texte);

        foreach ($lignes as $index => $ligne) {
            $ligneNettoyee = trim($ligne);

            if (preg_match('/^[AÀ]\.?\s+((?:Madame|Monsieur)\b.*)$/iu', $ligneNettoyee, $correspondance)) {
                $texteBloc = rtrim(trim($correspondance[1]), " \t,.;:");

                return $texteBloc === '' ? null : mb_substr($texteBloc, 0, 255);
            }

            if (! preg_match('/^[AÀ]\.?$/u', $ligneNettoyee)) {
                continue;
            }

            $bloc = [];

            for ($i = $index + 1; $i < count($lignes) && count($bloc) < 4; $i++) {
                $suivante = trim($lignes[$i]);

                if ($suivante === '') {
                    break;
                }

                if ($bloc === [] && ! preg_match('/^(?:Madame|Monsieur)\b/iu', $suivante)) {
                    break;
                }

                $bloc[] = $suivante;
            }

            if ($bloc === []) {
                continue;
            }

            $texteBloc = rtrim(implode("\n", $bloc), " \t,.;:");

            return $texteBloc === '' ? null : mb_substr($texteBloc, 0, 255);
        }

        return null;
    }

    // Extrait l'organisation expéditrice d'un courrier d'entreprise, d'après sa forme juridique ou la mise en page, sans jamais imposer de valeur.
    public static function extraireExpediteurOrganisation(?string $texte): ?string
    {
        if (blank($texte)) {
            return null;
        }

        // Reconnaît l'intitulé « Raison sociale ».
        if (preg_match('/\b(?:Exp[ée]diteur|Raison\s+sociale)\s*[:\-]\s*(.+)/iu', $texte, $correspondance)) {
            $expediteur = trim($correspondance[1]);

            return $expediteur === '' ? null : mb_substr($expediteur, 0, 255);
        }

        $mot = self::motDuNom();

        // Reconnaît une forme juridique en suffixe, sur une même ligne.
        if (preg_match_all('/\b((?:'.$mot.'[ \t]+){1,6}(?:Sarl|SARL|SUARL|SA|S\.A\.|GIE|PLC|Co\.?\s+Ltd|Ltd|Limited))(?![\wÀ-ÿ])/u', $texte, $correspondances)) {
            if ($organisation = self::premiereOrganisationHorsNsia($correspondances[1])) {
                return $organisation;
            }
        }

        // Reconnaît une forme juridique en préfixe.
        if (preg_match_all('/\b((?:Ets|[EÉ]tablissements|Cabinet)[ \t]+'.$mot.'(?:[ \t]+'.$mot.'){0,4})(?![\wÀ-ÿ])/u', $texte, $correspondances)) {
            if ($organisation = self::premiereOrganisationHorsNsia($correspondances[1])) {
                return $organisation;
            }
        }

        // Reconnaît une auto-présentation comme « La société X » ou « Notre firme X ».
        if (preg_match_all('/\b(?:[Ll]a\s+[Ss]oci[ée]t[ée]|[Ll][\'’][Ee]ntreprise|[Ll]e\s+[Gg]roupe|[Ll]a\s+[Cc]ompagnie|[Nn]otre\s+(?:firme|soci[ée]t[ée]|entreprise|groupe|compagnie|cabinet))\s+('.$mot.'(?:[ \t]+'.$mot.'){0,4})(?![\wÀ-ÿ])/u', $texte, $correspondances)) {
            if ($organisation = self::premiereOrganisationHorsNsia($correspondances[1])) {
                return $organisation;
            }
        }

        if ($organisation = self::organisationPresDunBlocCoordonnees($texte)) {
            return $organisation;
        }

        return self::organisationDepuisDomaineEmail($texte);
    }

    // Se rabat en dernier recours sur le nom de domaine de l'adresse e-mail, sauf pour un fournisseur public.
    private static function organisationDepuisDomaineEmail(string $texte): ?string
    {
        $email = self::extraireExpediteurEmail($texte);

        if ($email === null || ! str_contains($email, '@')) {
            return null;
        }

        $domaine = Str::after($email, '@');
        $segment = Str::before($domaine, '.');

        if ($segment === '' || mb_strlen($segment) < 3) {
            return null;
        }

        $fournisseursGeneriques = [
            'gmail', 'yahoo', 'hotmail', 'outlook', 'live', 'icloud', 'aol',
            'protonmail', 'gmx', 'orange', 'laposte', 'free', 'wanadoo',
            'yandex', 'zoho', 'mail',
        ];

        if (in_array(mb_strtolower($segment), $fournisseursGeneriques, true)) {
            return null;
        }

        if (str_contains(mb_strtoupper(Str::ascii($segment)), 'NSIA')) {
            return null;
        }

        return mb_convert_case($segment, MB_CASE_TITLE);
    }

    // Définit le motif d'un nom : mots capitalisés et connecteurs courants.
    private static function motDuNom(): string
    {
        return '(?:(?:[dl][\'’])?[A-ZÉÈÀ][\wÀ-ÿ.\'-]*|du|des|de|la|le|et)';
    }

    // Cherche en dernier recours le nom près d'un bloc de coordonnées, sur des lignes en majuscules.
    private static function organisationPresDunBlocCoordonnees(string $texte): ?string
    {
        $lignes = preg_split('/\r\n|\r|\n/', $texte);
        // Accepte « N° » devant « RC » et des points dans « N.I.U. ».
        $marqueur = '/(?:N°\s*)?RC\b|RCCM|Contribuable|N\.?\s?I\.?\s?U\.?\s*:|B\.?\s?P\.?\s*\d|T[ée]l[ée]?(?:phone)?\s*[:.]?\s*\(?\+?\d|Contacts?\s*:|Immatriculation|(?:Pour\s+(?:la|le)\s+)?(?:La|Le)\s+Direction(?:\s+G[ée]n[ée]rale)?\b/iu';

        foreach ($lignes as $index => $ligne) {
            if (! preg_match($marqueur, $ligne)) {
                continue;
            }

            foreach (self::lignesVoisines($lignes, $index) as $candidat) {
                $candidat = trim($candidat);

                if ($candidat === '' || ! str_contains($candidat, ' ')) {
                    continue;
                }

                if (str_contains(mb_strtoupper(Str::ascii($candidat)), 'NSIA')) {
                    continue;
                }

                // N'accepte qu'une ligne entièrement en majuscules, les motifs précédents ayant déjà parcouru tout le document.
                if (preg_match('/^[A-ZÀ-ÖØ-Þ0-9&.,\'’\/\-\s]{3,80}$/u', $candidat) === 1) {
                    return mb_substr($candidat, 0, 255);
                }
            }
        }

        return null;
    }

    // Donne les lignes autour d'un marqueur, des plus proches aux plus éloignées, sans franchir de ligne vide.
    private static function lignesVoisines(array $lignes, int $index): array
    {
        $candidats = [$lignes[$index]];

        foreach ([-1, 1] as $direction) {
            for ($decalage = 1; $decalage <= 3; $decalage++) {
                $voisinIndex = $index + $direction * $decalage;

                if (! isset($lignes[$voisinIndex]) || trim($lignes[$voisinIndex]) === '') {
                    break;
                }

                $candidats[] = $lignes[$voisinIndex];
            }
        }

        return $candidats;
    }

    // Extrait le téléphone de l'expéditeur après un marqueur, ou un numéro précédé d'un indicatif africain.
    public static function extraireExpediteurTelephone(?string $texte): ?string
    {
        if (blank($texte)) {
            return null;
        }

        // N'accepte plus la barre oblique, pour ne garder que le premier numéro.
        if (preg_match('/\bContacts?\s*:\s*(\(?\+?\d[\d\s\-.()]*\d)/iu', $texte, $correspondance)) {
            return mb_substr(trim($correspondance[1]), 0, 255);
        }

        if (preg_match('/\bT[ée]l[ée]?(?:phone)?\s*[:.]?\s*(\(?\+?\d[\d\s\-.()]*\d)/iu', $texte, $correspondance)) {
            return mb_substr(trim($correspondance[1]), 0, 255);
        }

        $indicatifs = implode('|', self::INDICATIFS_TELEPHONIQUES_AFRICAINS);

        if (preg_match('/\+(?:'.$indicatifs.')[\d\s\-.()]{4,20}\d/u', $texte, $correspondance)) {
            return mb_substr(trim($correspondance[0]), 0, 255);
        }

        return null;
    }

    // Liste les indicatifs téléphoniques africains, du plus long au plus court.
    private const INDICATIFS_TELEPHONIQUES_AFRICAINS = [
        '211', '212', '213', '216', '218', '220', '221', '222', '223', '224',
        '225', '226', '227', '228', '229', '230', '231', '232', '233', '234',
        '235', '236', '237', '238', '239', '240', '241', '242', '243', '244',
        '245', '248', '249', '250', '251', '252', '253', '254', '255', '256',
        '257', '258', '260', '261', '262', '263', '264', '265', '266', '267',
        '268', '269', '290', '291', '20', '27',
    ];

    // Extrait l'e-mail de l'expéditeur, sans marqueur, d'après son format.
    public static function extraireExpediteurEmail(?string $texte): ?string
    {
        if (blank($texte)) {
            return null;
        }

        if (preg_match('/\b[\w.+-]+@[\w-]+(?:\.[\w-]+)+\b/u', $texte, $correspondance)) {
            return mb_substr($correspondance[0], 0, 255);
        }

        return null;
    }

    // Extrait l'adresse de l'expéditeur, après « Adresse » ou « Siège », sinon à partir d'une boîte postale.
    public static function extraireExpediteurAdresse(?string $texte): ?string
    {
        if (blank($texte)) {
            return null;
        }

        if (preg_match('/\b(?:Adresse|Si[èe]ge(?:\s+social)?)\s*[:\-]\s*([^\n]+)/iu', $texte, $correspondance)) {
            $adresse = trim($correspondance[1]);

            return $adresse === '' ? null : mb_substr($adresse, 0, 255);
        }

        if (preg_match('/\bB\.?\s?P\.?\s*[,;:]?\s*\d[^\n]*/iu', $texte, $correspondance)) {
            $adresse = preg_replace('/\s*[-–]\s*(?:Mail|E-?mail)\s*:?\s*$/iu', '', trim($correspondance[0]));

            return $adresse === '' ? null : mb_substr($adresse, 0, 255);
        }

        return null;
    }

    // Extrait le nom de l'expéditeur après « Je soussigné(e) » ou « Signé : ».
    public static function extraireExpediteurNom(?string $texte): ?string
    {
        if (blank($texte)) {
            return null;
        }

        if (preg_match('/\bJe\s+soussign[ée]e?\s*,?\s*(?:Madame|Monsieur)?\s*([^,\n]{3,80})/iu', $texte, $correspondance)) {
            $nom = trim($correspondance[1]);

            return $nom === '' ? null : mb_substr($nom, 0, 255);
        }

        if (preg_match('/\b(?:Sign[ée]e?|Signature)\s*[:\-]\s*([^\n]{3,80})/iu', $texte, $correspondance)) {
            $nom = trim($correspondance[1]);

            return $nom === '' ? null : mb_substr($nom, 0, 255);
        }

        return null;
    }

    // Déduit le mode de réception d'un e-mail imprimé ou d'un fax, d'après leurs traces dans le texte.
    public static function extraireModeReception(?string $texte): ?string
    {
        if (blank($texte)) {
            return null;
        }

        // Reconnaît l'en-tête d'un e-mail imprimé.
        if (preg_match('/\b(?:De|From)\s*:\s*\S+@\S+/iu', $texte)) {
            return 'email';
        }

        // Reconnaît le bandeau de télécopie, avec le mot « fax » et un compte de pages.
        $motCleFax = '(?:FAX|TX|RX|T[ée]l[ée]copie)';

        if (preg_match('/\b'.$motCleFax.'\b.{0,40}\d{1,3}\s*\/\s*\d{1,3}|\d{1,3}\s*\/\s*\d{1,3}.{0,40}\b'.$motCleFax.'\b/iu', $texte)) {
            return 'fax';
        }

        return null;
    }

    // Extrait le numéro du registre du commerce, qui peut être précédé ou suivi de « N° ».
    public static function extraireExpediteurRc(?string $texte): ?string
    {
        if (blank($texte)) {
            return null;
        }

        // Termine le numéro sur un chiffre, pour ne pas avaler un mot collé juste après.
        if (preg_match('/\bRC\s*(?:N°)?\s*[\/:]\s*[\w\/\-]{2,29}\d/u', $texte, $correspondance)) {
            return mb_substr(trim($correspondance[0]), 0, 255);
        }

        return null;
    }

    // Extrait le numéro d'identifiant fiscal, avec ou sans étiquette, d'après sa forme.
    public static function extraireExpediteurNiu(?string $texte): ?string
    {
        if (blank($texte)) {
            return null;
        }

        if (preg_match('/\bN\.?\s?(?:[IL]\.?\s?U|U\.?\s?[IL])\.?\s*:?\s*([\w]{5,20})/u', $texte, $correspondance)) {
            return mb_substr(trim($correspondance[1]), 0, 255);
        }

        if (preg_match('/\bContribuable\s*:?\s*([\w]{5,20})/iu', $texte, $correspondance)) {
            return mb_substr(trim($correspondance[1]), 0, 255);
        }

        // Reconnaît l'abréviation « Contr. N° » de « Contribuable ».
        if (preg_match('/\bCont(?:r)?\.?\s*N°\s*:?\s*([\w]{5,20})/iu', $texte, $correspondance)) {
            return mb_substr(trim($correspondance[1]), 0, 255);
        }

        // Reconnaît l'ordre inversé « N° Cont. ».
        if (preg_match('/\bN°\s*Cont(?:r)?\.?\s*:?\s*([\w]{5,20})/iu', $texte, $correspondance)) {
            return mb_substr(trim($correspondance[1]), 0, 255);
        }

        // Accepte « N° » seul comme étiquette, à condition que la forme soit celle d'un numéro fiscal.
        if (preg_match('/\bN°\s*:?\s*([PM]\d{6,15}[A-Za-z]?)\b/u', $texte, $correspondance)) {
            return mb_substr(trim($correspondance[1]), 0, 255);
        }

        if (preg_match('/\bRC\s*(?:N°)?\s*[\/:]\s*[\w\/\-]{3,30}\s*[|\-–]?\s*([PM]\d{6,15}[A-Za-z]?)\b/u', $texte, $correspondance)) {
            return mb_substr(trim($correspondance[1]), 0, 255);
        }

        return null;
    }

    // Écarte l'organisation NSIA elle-même, sur toutes les correspondances trouvées.
    private static function premiereOrganisationHorsNsia(array $candidats): ?string
    {
        // Retire du nom une formule d'introduction comme « L'entreprise ».
        $introduction = '/^(?:[Ll]a\s+[Ss]oci[ée]t[ée]|[Ll][\'’][Ee]ntreprise|[Ll]e\s+[Gg]roupe|[Ll]a\s+[Cc]ompagnie|[Nn]otre\s+(?:firme|soci[ée]t[ée]|entreprise|groupe|compagnie|cabinet))\s+/u';

        foreach ($candidats as $candidat) {
            $candidat = trim(preg_replace($introduction, '', trim($candidat)));

            if ($candidat === '' || str_contains(mb_strtoupper(Str::ascii($candidat)), 'NSIA')) {
                continue;
            }

            return mb_substr($candidat, 0, 255);
        }

        return null;
    }

    public static function motifQualite(string $texte, ?int $confiance): string
    {
        if (mb_strlen($texte) < self::longueurMinimaleTexte()) {
            return 'Aucun texte (ou presque) reconnu - scan illisible, page manuscrite ou vide. Un nouveau scan est recommandé.';
        }

        return "Texte reconnu mais confiance faible ({$confiance} %, minimum ".self::confianceMinimale().' %) - scan probablement flou ou mal cadré. Un nouveau scan est recommandé.';
    }

    public static function messageLisible(?Throwable $exception): string
    {
        $message = $exception?->getMessage() ?? '';

        if (str_contains($message, 'Pdf reading is not supported')) {
            return 'Le serveur ne peut pas lire les PDF (Ghostscript absent). '
                .'Numérisez en image (JPG/PNG) ou demandez l\'installation de Ghostscript, puis relancez la numérisation.';
        }

        if (str_contains($message, 'tesseract') && str_contains($message, 'not found')) {
            return 'Le moteur OCR (Tesseract) est introuvable sur le serveur - vérifier TESSERACT_PATH.';
        }

        if (str_contains($message, "Can't open") || str_contains($message, 'read_params_file')) {
            return 'Configuration OCR incomplète sur le serveur : le dossier tessdata (TESSERACT_TESSDATA_PATH) doit contenir '
                .'les fichiers de configuration de Tesseract (sous-dossier configs/, notamment "tsv"). Le document n\'est pas en cause.';
        }

        return 'Le traitement OCR a échoué. Le détail technique est dans le journal serveur ; vous pouvez relancer la numérisation.';
    }
}
