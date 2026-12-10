// Affiche un document en pages images filigranées reçues du serveur, sans texte à sélectionner, clic droit, glisser-déposer ni impression.
//
// Garde le même contrat pour toutes les pages : obtenir la visionneuse, charger, zoomer et changer de page.
//
// Impose que le code appelant vive dans une méthode de l'objet Alpine, car une expression brute avec try et catch n'est pas acceptée.

import { traduire } from './traduire';

class ApercuDocument {
    constructor() {
        this.url = null;
        this.manifeste = null; // { pages: [{ url, largeur, hauteur }] }
        this.boite = null;
        this.conteneur = null;
        this.limiterHauteur = false;
        this.echelle = 1;
        // Calcule l'échelle « 100 % » pour que la page entière tienne dans la zone visible.
        this.echelleBase = 1;
        // Affiche une page à la fois, avec navigation.
        this.pageActuelle = 1;
        this.numPages = 1;
        // Garde les images déjà reçues, pour qu'un zoom ne redemande pas la page au serveur.
        this.images = new Map();
        // Compte les rendus pour éviter que deux rendus qui se chevauchent empilent la même page.
        this.idRendu = 0;
        this.attente = null;
    }

    // Dessine la page dans le conteneur, en limitant la hauteur dans les fenêtres agrandies.
    async charger(url, boite, conteneur, avecTexte = true, limiterHauteur = false) {
        if (! boite || ! conteneur) {
            throw new Error(traduire('Conteneur d’aperçu introuvable dans la page.'));
        }

        this.url = url;
        this.boite = boite;
        this.conteneur = conteneur;
        this.limiterHauteur = limiterHauteur;
        proteger(boite);

        // Redessine à la page et au zoom où en était l'utilisateur quand l'élément est recréé.
        if (this.manifeste) {
            await this.rendre();
            this.signaler();

            return;
        }

        const reponse = await fetch(url, { credentials: 'same-origin', headers: { Accept: 'application/json' } });

        if (reponse.status === 403) {
            throw new Error(traduire('Accès refusé à ce document.'));
        }

        if (reponse.status === 404) {
            throw new Error(traduire('Document introuvable sur le stockage - signalez-le à un administrateur.'));
        }

        if (! reponse.ok) {
            throw new Error(traduire('Réponse HTTP :code en récupérant l’aperçu.', { code: reponse.status }));
        }

        const donnees = await reponse.json();

        if (! donnees.pret) {
            this.attendre(donnees);

            return;
        }

        if (! donnees.pages.length) {
            this.afficherMessage(donnees.message);

            return;
        }

        this.manifeste = donnees;
        this.numPages = donnees.pages.length;
        this.pageActuelle = 1;
        this.images.clear();

        // Laisse une marge de 2 à 4 % pour qu'un arrondi n'ajoute pas de barre de défilement.
        const premiere = donnees.pages[0];
        this.echelleBase = limiterHauteur
            ? Math.min(boite.clientWidth / premiere.largeur, boite.clientHeight / premiere.hauteur) * 0.96
            : (boite.clientWidth / premiere.largeur) * 0.98;
        this.echelle = this.echelleBase;

        await this.rendre();
        this.signaler();
    }

    // Prend 100 pour l'échelle de base et 200 pour deux fois plus grand.
    async zoomer(pourcentage) {
        this.echelle = this.echelleBase * (pourcentage / 100);

        await this.rendre();
    }

    async rendre() {
        if (! this.manifeste || ! this.conteneur) {
            return;
        }

        const idRendu = ++this.idRendu;
        const numero = this.pageActuelle;
        const page = this.manifeste.pages[numero - 1];
        let image = this.images.get(numero);

        if (! image) {
            image = new Image();
            image.alt = '';
            image.draggable = false;
            image.className = 'block select-none bg-white shadow-sm pointer-events-none';
            image.src = page.url;

            try {
                await image.decode();
            } catch (erreur) {
                console.error('[document-preview] page indisponible', numero, erreur);

                if (idRendu === this.idRendu) {
                    this.afficherMessage(traduire('Page indisponible - réessayez dans un instant.'));
                }

                return;
            }

            this.images.set(numero, image);
        }

        if (idRendu !== this.idRendu) {
            return;
        }

        const largeur = Math.round(page.largeur * this.echelle);
        const hauteur = Math.round(page.hauteur * this.echelle);

        // Fixe la taille d'affichage en style direct, pour qu'aucune règle globale n'étire l'image.
        image.style.width = `${largeur}px`;
        image.style.height = `${hauteur}px`;

        const enveloppe = document.createElement('div');
        enveloppe.className = 'relative mx-auto';
        enveloppe.style.width = `${largeur}px`;
        enveloppe.style.height = `${hauteur}px`;
        enveloppe.appendChild(image);

        this.conteneur.replaceChildren(enveloppe);
        this.ajusterHauteur();
    }

    async pageSuivante() {
        if (this.pageActuelle >= this.numPages) {
            return;
        }

        this.pageActuelle++;

        await this.rendre();
    }

    async pagePrecedente() {
        if (this.pageActuelle <= 1) {
            return;
        }

        this.pageActuelle--;

        await this.rendre();
    }

    // Attend en temps réel les pages pas encore prêtes, avec un bouton « Réessayer » si le temps réel est indisponible.
    attendre(donnees) {
        this.afficherMessage(donnees.message, true);

        if (this.attente || ! window.Echo || ! donnees.canal) {
            return;
        }

        const canal = window.Echo.private(donnees.canal);
        const surPret = () => {
            canal.stopListening(donnees.evenement, surPret);
            this.attente = null;
            this.recharger();
        };

        canal.listen(donnees.evenement, surPret);
        this.attente = { canal, evenement: donnees.evenement, surPret };
    }

    async recharger() {
        this.manifeste = null;

        try {
            await this.charger(this.url, this.boite, this.conteneur, true, this.limiterHauteur);
        } catch (erreur) {
            this.afficherMessage(erreur.message ?? String(erreur));
        }
    }

    afficherMessage(texte, avecReessai = false) {
        if (! this.conteneur) {
            return;
        }

        const bloc = document.createElement('div');
        bloc.className = 'flex flex-col items-center gap-2 p-6 text-center text-sm text-zinc-600';
        bloc.textContent = texte;

        if (avecReessai) {
            const bouton = document.createElement('button');
            bouton.type = 'button';
            bouton.className = 'text-sm text-blue-700 underline';
            bouton.textContent = traduire('Réessayer');
            bouton.addEventListener('click', () => this.recharger());
            bloc.appendChild(bouton);
        }

        this.conteneur.replaceChildren(bloc);
        this.ajusterHauteur();
    }

    // Ajuste la zone au contenu, sans bande vide ni défilement, sauf dans une fenêtre à hauteur plafonnée.
    ajusterHauteur() {
        if (this.boite && ! this.limiterHauteur) {
            this.boite.style.height = `${this.conteneur.scrollHeight}px`;
        }
    }

    // Prévient l'objet Alpine quand le document arrive après coup, avec le nombre de pages et la page courante.
    signaler() {
        this.boite?.dispatchEvent(new CustomEvent('apercu-charge', {
            bubbles: true,
            detail: { numPages: this.numPages, pageActuelle: this.pageActuelle },
        }));
    }
}

// Désactive le clic droit, le glisser-déposer et la copie sur la zone du document.
function proteger(element) {
    if (! element || element._protege) {
        return;
    }

    element._protege = true;

    for (const evenement of ['contextmenu', 'dragstart', 'copy', 'cut']) {
        element.addEventListener(evenement, (e) => e.preventDefault());
    }
}

// Garde une visionneuse par clé, pour que la miniature et la fenêtre agrandie d'un même document aient chacune leur état.
const registre = new Map();

// Permet de faire glisser le document avec la souris.
function activerDeplacement(element) {
    if (! element || element._panActif) {
        return;
    }

    element._panActif = true;
    element.style.cursor = 'grab';

    let enCours = false;
    let depart = { x: 0, y: 0, scrollLeft: 0, scrollTop: 0 };

    element.addEventListener('pointerdown', (e) => {
        // Ne réagit qu'au bouton principal, jamais sur un bouton ou un lien.
        if (e.button !== 0 || e.target.closest('button, a')) {
            return;
        }

        enCours = true;
        depart = { x: e.clientX, y: e.clientY, scrollLeft: element.scrollLeft, scrollTop: element.scrollTop };
        element.style.cursor = 'grabbing';
        element.setPointerCapture(e.pointerId);
    });

    element.addEventListener('pointermove', (e) => {
        if (! enCours) {
            return;
        }

        element.scrollLeft = depart.scrollLeft - (e.clientX - depart.x);
        element.scrollTop = depart.scrollTop - (e.clientY - depart.y);
    });

    const relacher = () => {
        enCours = false;
        element.style.cursor = 'grab';
    };

    element.addEventListener('pointerup', relacher);
    element.addEventListener('pointercancel', relacher);
}

// Zoome avec Ctrl ou Cmd et la molette, la molette seule faisant défiler.
function activerZoomMolette(element, onZoom) {
    if (! element || element._zoomMoletteActif) {
        return;
    }

    element._zoomMoletteActif = true;

    element.addEventListener('wheel', (e) => {
        if (! (e.ctrlKey || e.metaKey)) {
            return;
        }

        // Empêche Ctrl et la molette de zoomer aussi toute la page du navigateur.
        e.preventDefault();
        onZoom(e.deltaY < 0 ? 10 : -10);
    }, { passive: false });
}

window.DocumentPreview = {
    obtenir(cle) {
        if (! registre.has(cle)) {
            registre.set(cle, new ApercuDocument());
        }

        return registre.get(cle);
    },
    activerDeplacement,
    activerZoomMolette,
};
