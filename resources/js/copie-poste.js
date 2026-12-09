// Tient à jour, dans un dossier choisi sur l'ordinateur, les dossiers de la personne et les fichiers qu'elle a ajoutés
// (File System Access : Chrome et Edge sur ordinateur, site en https). Ne supprime jamais un fichier, sauf pour le
// déplacer quand son courrier change de dossier : cette copie sert aussi de sauvegarde.

const BASE = 'gec-copie-poste';
const INTERVALLE = 2 * 60 * 1000;
const PAUSE = 250;

const balise = () => document.querySelector('meta[name="gec-copie-poste"]');
const utilisateur = () => balise()?.dataset.utilisateur ?? null;
const priseEnCharge = () => 'showDirectoryPicker' in window && 'indexedDB' in window && 'locks' in navigator;
const attendre = (ms) => new Promise((resoudre) => setTimeout(resoudre, ms));

function base() {
    return new Promise((resoudre, rejeter) => {
        const demande = indexedDB.open(BASE, 1);
        demande.onupgradeneeded = () => {
            demande.result.createObjectStore('reglages');
            demande.result.createObjectStore('fichiers');
        };
        demande.onsuccess = () => resoudre(demande.result);
        demande.onerror = () => rejeter(demande.error);
    });
}

async function acces(magasin, mode, action) {
    const db = await base();

    try {
        return await new Promise((resoudre, rejeter) => {
            const demande = action(db.transaction(magasin, mode).objectStore(magasin));
            demande.onsuccess = () => resoudre(demande.result);
            demande.onerror = () => rejeter(demande.error);
        });
    } finally {
        db.close();
    }
}

const lire = (magasin, cle) => acces(magasin, 'readonly', (s) => s.get(cle));
const ecrire = (magasin, cle, valeur) => acces(magasin, 'readwrite', (s) => s.put(valeur, cle));
const effacer = (magasin, cle) => acces(magasin, 'readwrite', (s) => s.delete(cle));

// Un segment venu du serveur ne doit jamais sortir du dossier choisi.
const segments = (chemin) => chemin.split('/').filter((s) => s !== '' && s !== '.' && s !== '..');

async function dossier(racine, parties, creer) {
    let courant = racine;

    for (const nom of parties) {
        courant = await courant.getDirectoryHandle(nom, { create: creer });
    }

    return courant;
}

async function fichierExistant(racine, chemin) {
    try {
        const parties = segments(chemin);
        const nom = parties.pop();

        return await (await dossier(racine, parties, false)).getFileHandle(nom);
    } catch {
        return null;
    }
}

async function deposer(racine, chemin, contenu) {
    const parties = segments(chemin);
    const nom = parties.pop();
    const cible = await (await dossier(racine, parties, true)).getFileHandle(nom, { create: true });
    const flux = await cible.createWritable();

    await flux.write(contenu);
    await flux.close();
}

// Retire l'ancien emplacement d'un fichier déplacé, puis les dossiers qu'il laisse vides.
async function retirer(racine, chemin, aGarder) {
    const parties = segments(chemin);
    let nom = parties.pop();

    try {
        await (await dossier(racine, parties, false)).removeEntry(nom);

        while (parties.length > 1 && !aGarder.has(parties.join('/'))) {
            nom = parties.pop();
            await (await dossier(racine, parties, false)).removeEntry(nom);
        }
    } catch {
        // Dossier non vide ou fichier déjà retiré par la personne : on laisse tel quel.
    }
}

// Met le dossier choisi à jour d'après la liste du serveur. Exposée seule pour pouvoir être essayée.
async function synchroniserDans(racine, qui, adresse) {
    const reponse = await fetch(adresse, { headers: { Accept: 'application/json' }, credentials: 'same-origin', redirect: 'error' });

    if (!reponse.ok) {
        throw new Error(`Liste indisponible (${reponse.status})`);
    }

    const liste = await reponse.json();
    const aGarder = new Set(liste.dossiers.map((d) => segments(d).join('/')));
    const bilan = { ecrits: 0, deplaces: 0, inchanges: 0, erreurs: 0 };

    for (const chemin of liste.dossiers) {
        await dossier(racine, segments(chemin), true);
    }

    for (const fichier of liste.fichiers) {
        const cle = `${qui}:${fichier.cle}`;

        try {
            const connu = await lire('fichiers', cle);
            const ancien = connu ? await fichierExistant(racine, connu.chemin) : null;

            if (ancien && connu.signature === fichier.signature && connu.chemin === fichier.chemin) {
                bilan.inchanges++;
                continue;
            }

            if (ancien && connu.signature === fichier.signature) {
                // Reclassé : déplace la copie déjà présente, sans la redemander au serveur.
                await deposer(racine, fichier.chemin, await ancien.getFile());
                await retirer(racine, connu.chemin, aGarder);
                bilan.deplaces++;
            } else {
                const recu = await fetch(fichier.adresse, { credentials: 'same-origin', redirect: 'error' });

                if (recu.status === 429) {
                    // Trop de demandes : la suite viendra au prochain passage.
                    break;
                }

                if (!recu.ok) {
                    throw new Error(`Fichier indisponible (${recu.status})`);
                }

                await deposer(racine, fichier.chemin, await recu.blob());

                if (connu && connu.chemin !== fichier.chemin) {
                    await retirer(racine, connu.chemin, aGarder);
                }

                bilan.ecrits++;
                await attendre(PAUSE);
            }

            await ecrire('fichiers', cle, { chemin: fichier.chemin, signature: fichier.signature });
        } catch (erreur) {
            console.warn('Copie sur cet ordinateur :', fichier.chemin, erreur);
            bilan.erreurs++;
        }
    }

    return bilan;
}

// « absent » (aucun dossier choisi), « permission » (à réautoriser) ou « pret ».
async function etat() {
    const qui = utilisateur();

    if (!qui || !priseEnCharge()) {
        return { etat: 'indisponible' };
    }

    const reglage = await lire('reglages', qui);

    if (!reglage) {
        return { etat: 'absent' };
    }

    const permission = await reglage.handle.queryPermission({ mode: 'readwrite' });

    return { etat: permission === 'granted' ? 'pret' : 'permission', reglage, nom: reglage.handle.name };
}

async function synchroniser(force = false) {
    const { etat: situation, reglage } = await etat();
    const qui = utilisateur();

    if (situation !== 'pret' || (!force && Date.now() - (reglage.le ?? 0) < INTERVALLE)) {
        return null;
    }

    // Un seul onglet à la fois.
    return navigator.locks.request(`${BASE}:${qui}`, { ifAvailable: true }, async (verrou) => {
        if (!verrou) {
            return null;
        }

        const bilan = await synchroniserDans(reglage.handle, qui, balise().content);
        await ecrire('reglages', qui, { ...reglage, le: Date.now(), bilan });
        window.dispatchEvent(new CustomEvent('gec-copie-poste'));

        return bilan;
    });
}

async function choisir() {
    const choisi = await window.showDirectoryPicker({ id: 'gec-copie', mode: 'readwrite', startIn: 'documents' });
    const racine = await choisi.getDirectoryHandle('GEC', { create: true });
    const qui = utilisateur();

    // Nouveau dossier : tout est à recopier.
    const cles = await acces('fichiers', 'readonly', (s) => s.getAllKeys());
    for (const cle of cles.filter((c) => c.startsWith(`${qui}:`))) {
        await effacer('fichiers', cle);
    }

    await ecrire('reglages', qui, { handle: racine });
}

async function reautoriser() {
    const reglage = await lire('reglages', utilisateur());

    return (await reglage?.handle.requestPermission({ mode: 'readwrite' })) === 'granted';
}

const arreter = () => effacer('reglages', utilisateur());

const enArrierePlan = () => synchroniser().catch((erreur) => console.warn('Copie sur cet ordinateur :', erreur));

window.GecCopiePoste = { priseEnCharge, etat, choisir, reautoriser, arreter, synchroniser, synchroniserDans };

document.addEventListener('livewire:navigated', enArrierePlan);
window.addEventListener('focus', enArrierePlan);
setInterval(enArrierePlan, INTERVALLE);

document.addEventListener('livewire:init', () => {
    // Après un enregistrement, la copie part tout de suite.
    window.Livewire.on('courrier-enregistre', () => setTimeout(() => synchroniser(true).catch(console.warn), 3000));
});

document.addEventListener('alpine:init', () => {
    window.Alpine.data('copiePoste', () => ({
        etat: 'chargement',
        nom: '',
        bilan: null,
        enCours: false,
        erreur: false,
        masque: sessionStorage.getItem('gec-copie-masquee') === '1',

        init() {
            this.actualiser();
            this.ecouteur = () => this.actualiser();
            window.addEventListener('gec-copie-poste', this.ecouteur);
        },

        destroy() {
            window.removeEventListener('gec-copie-poste', this.ecouteur);
        },

        async actualiser() {
            const situation = await etat();
            this.etat = situation.etat;
            this.nom = situation.nom ?? '';
            this.bilan = situation.reglage?.bilan ?? null;
        },

        async executer(action) {
            this.enCours = true;
            this.erreur = false;

            try {
                await action();
            } catch (erreur) {
                // La fermeture de la fenêtre de choix n'est pas une erreur.
                this.erreur = erreur.name !== 'AbortError';
                console.warn(erreur);
            }

            await this.actualiser();
            this.enCours = false;
        },

        choisir() {
            return this.executer(async () => {
                await choisir();
                await synchroniser(true);
            });
        },

        autoriser() {
            return this.executer(async () => {
                if (await reautoriser()) {
                    await synchroniser(true);
                }
            });
        },

        maintenant() {
            return this.executer(() => synchroniser(true));
        },

        arreter() {
            return this.executer(arreter);
        },

        plusTard() {
            sessionStorage.setItem('gec-copie-masquee', '1');
            this.masque = true;
        },
    }));
});
