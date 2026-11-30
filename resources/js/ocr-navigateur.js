// Essai (2026-11-30) : lit un document par OCR dans le navigateur de l'agent (Tesseract.js, WebAssembly), sans le serveur.
// Le moteur, ses langues (français + anglais) et le visualiseur PDF sont chargés à la demande depuis GEC (public/ocr) :
// rien ne sort de NSIA, et rien n'est chargé tant qu'on ne lit pas un document.
// Ne remplace pas encore l'OCR du serveur : sert à comparer la vitesse et la qualité.

let moteurPret = null;
let rapport = () => {};

// Crée (une fois) le travailleur Tesseract, qui garde son modèle en mémoire entre deux documents.
async function moteur() {
    if (!moteurPret) {
        moteurPret = (async () => {
            const { createWorker } = await import('tesseract.js');

            return createWorker('fra+eng', 1, {
                workerPath: '/ocr/worker.min.js',
                corePath: '/ocr/core',
                langPath: '/ocr/lang',
                gzip: false,
                workerBlobURL: false,
                logger: (m) => rapport(m),
            });
        })().catch((erreur) => {
            moteurPret = null;
            throw erreur;
        });
    }

    return moteurPret;
}

// Dessine chaque page d'un PDF en image, à environ 200 dpi (assez net pour lire, sans saturer la mémoire du poste).
async function pagesDuPdf(fichier, surPage, dpi = 200, pagesMax = Infinity) {
    const pdfjs = await import('pdfjs-dist/build/pdf.mjs');
    const urlTravailleur = (await import('pdfjs-dist/build/pdf.worker.min.mjs?url')).default;

    pdfjs.GlobalWorkerOptions.workerSrc = urlTravailleur;

    const document = await pdfjs.getDocument({ data: await fichier.arrayBuffer() }).promise;

    for (let numero = 1; numero <= Math.min(document.numPages, pagesMax); numero++) {
        const page = await document.getPage(numero);
        const base = page.getViewport({ scale: 1 });
        const echelle = Math.min(dpi / 72, 3600 / Math.max(base.width, base.height));
        const vue = page.getViewport({ scale: echelle });
        const toile = window.document.createElement('canvas');

        toile.width = Math.ceil(vue.width);
        toile.height = Math.ceil(vue.height);
        await page.render({ canvasContext: toile.getContext('2d'), viewport: vue }).promise;
        await surPage(toile, numero, document.numPages);
        toile.width = toile.height = 0;
        page.cleanup();
    }

    await document.destroy();
}

/**
 * Lit un fichier (PDF, JPG, PNG, TIFF) et renvoie { texte, confiance, pages, duree }.
 * suivi({ etape, page, pages, avancement }) est appelé pendant la lecture, pour une barre de progression.
 */
async function lire(fichier, suivi = () => {}) {
    const debut = performance.now();
    const travailleur = await moteur();
    const textes = [];
    const confiances = [];
    let pageEnCours = 1;
    let totalPages = 1;

    rapport = (m) => suivi({
        etape: m.status,
        page: pageEnCours,
        pages: totalPages,
        avancement: typeof m.progress === 'number' ? m.progress : 0,
    });

    const lireImage = async (image) => {
        const { data } = await travailleur.recognize(image);

        if (data.text.trim() !== '') textes.push(data.text.trim());
        if (typeof data.confidence === 'number') confiances.push(data.confidence);
    };

    if (estUnPdf(fichier)) {
        await pagesDuPdf(fichier, async (toile, numero, total) => {
            pageEnCours = numero;
            totalPages = total;
            await lireImage(toile);
        });
    } else {
        await lireImage(fichier);
    }

    return {
        texte: textes.join('\n\n'),
        confiance: confiances.length ? Math.round(confiances.reduce((a, b) => a + b, 0) / confiances.length) : null,
        pages: totalPages,
        duree: Math.round(performance.now() - debut),
    };
}

const estUnPdf = (fichier) => fichier.type === 'application/pdf' || /\.pdf$/i.test(fichier.name);

/**
 * Prépare l'aperçu du document choisi : une adresse d'image par page (10 pages au plus), valable dans cet onglet seulement.
 * Un format que le navigateur ne sait pas afficher (TIFF) donne une liste vide.
 */
async function apercu(fichier) {
    if (!estUnPdf(fichier)) {
        return /\.tiff?$/i.test(fichier.name) || fichier.type === 'image/tiff' ? [] : [URL.createObjectURL(fichier)];
    }

    const adresses = [];

    await pagesDuPdf(fichier, async (toile) => {
        const blob = await new Promise((resoudre) => toile.toBlob(resoudre, 'image/jpeg', 0.8));

        if (blob) adresses.push(URL.createObjectURL(blob));
    }, 100, 10);

    return adresses;
}

// Lit un scan importé par le dossier surveillé, puis dépose le texte sur le serveur (route brouillons.ocr).
// Une file passe les documents un par un, pour ne pas saturer le poste. Un échec de lecture remet le document au serveur.
// La route est appelée par fetch, et non par le composant Livewire : le texte arrive même si l'agent a changé de page entre-temps.
let fileDeLecture = Promise.resolve();

function lireEtEnvoyer(fichier, brouillonId) {
    const envoyer = async (corps) => {
        const reponse = await fetch(`/courriers/brouillons/${brouillonId}/ocr`, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-CSRF-TOKEN': window.document.querySelector('meta[name="csrf-token"]')?.content ?? '',
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: JSON.stringify(corps),
        });

        return reponse.ok;
    };

    fileDeLecture = fileDeLecture.then(async () => {
        try {
            const { texte, confiance } = await lire(fichier);

            await envoyer({ texte, confiance });
        } catch (erreur) {
            console.warn('[ocr-navigateur] lecture impossible, le serveur prend le relais :', erreur);

            try {
                await envoyer({ echec: true });
            } catch (e) {
                // Sans réponse du serveur, le moniteur d'erreurs reprendra ce document au bout de 30 minutes.
            }
        } finally {
            // Prévient la page ouverte, qui rafraîchit sa liste sans attendre le temps réel.
            window.Livewire?.dispatch('ocr-navigateur-termine');
        }
    });

    return fileDeLecture;
}

window.GecOcr = { lire, apercu, lireEtEnvoyer };

// Page d'essai : choisir un document, le lire, voir le texte, la confiance et la durée.
document.addEventListener('alpine:init', () => {
    window.Alpine.data('ocrEssai', () => ({
        fichier: null,
        enCours: false,
        etape: '',
        resultat: null,
        erreur: null,

        pages: [],
        apercuIndisponible: false,

        async choisir(evenement) {
            this.pages.forEach((adresse) => URL.revokeObjectURL(adresse));
            this.pages = [];
            this.apercuIndisponible = false;
            this.fichier = evenement.target.files[0] ?? null;
            this.resultat = null;
            this.erreur = null;

            if (!this.fichier) return;

            // Montre le document tout de suite, avant même la lecture.
            try {
                this.pages = await window.GecOcr.apercu(this.fichier);
                this.apercuIndisponible = this.pages.length === 0;
            } catch (e) {
                this.apercuIndisponible = true;
            }
        },

        async lancer() {
            if (!this.fichier || this.enCours) return;

            this.enCours = true;
            this.resultat = null;
            this.erreur = null;
            this.etape = '';

            try {
                this.resultat = await window.GecOcr.lire(this.fichier, (e) => {
                    this.etape = e.pages > 1 ? `${e.etape} (page ${e.page}/${e.pages})` : e.etape;
                });
            } catch (e) {
                this.erreur = e?.message || String(e);
            } finally {
                this.enCours = false;
            }
        },
    }));
});
