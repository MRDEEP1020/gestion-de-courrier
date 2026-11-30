// Fournit les fonctions du dossier surveillé, sans état, avec les API du navigateur File System Access et IndexedDB, Chrome et Edge seulement.

const EXTENSIONS_ACCEPTEES = ['pdf', 'jpg', 'jpeg', 'png', 'tif', 'tiff'];
// Filtre un peu plus large que le serveur, qui reste seul juge, pour ignorer le bruit évident.

// Range chaque scan enregistré dans un sous-dossier, que la lecture du premier niveau ne réimporte jamais.
const DOSSIER_RANGEMENT = 'Courriers enregistrés';

const DB_NOM = 'gec-scan-watcher';
const DB_VERSION = 1;
const STORE_DOSSIER = 'dossier';
const STORE_FICHIERS = 'fichiers';
const CLE_DOSSIER_COURANT = 'courant';
const PURGE_APRES_JOURS = 90;

function estPriseEnCharge() {
    return 'showDirectoryPicker' in window && 'indexedDB' in window;
}

function ouvrirDB() {
    return new Promise((resolve, reject) => {
        const requete = window.indexedDB.open(DB_NOM, DB_VERSION);

        requete.onupgradeneeded = () => {
            const db = requete.result;

            if (!db.objectStoreNames.contains(STORE_DOSSIER)) {
                db.createObjectStore(STORE_DOSSIER, { keyPath: 'id' });
            }

            if (!db.objectStoreNames.contains(STORE_FICHIERS)) {
                db.createObjectStore(STORE_FICHIERS, { keyPath: 'cle' });
            }
        };

        requete.onsuccess = () => resolve(requete.result);
        requete.onerror = () => reject(requete.error);
    });
}

function transaction(db, store, mode) {
    return db.transaction(store, mode).objectStore(store);
}

function demande(requeteIdb) {
    return new Promise((resolve, reject) => {
        requeteIdb.onsuccess = () => resolve(requeteIdb.result);
        requeteIdb.onerror = () => reject(requeteIdb.error);
    });
}

async function dossierEnregistre(db) {
    const resultat = await demande(transaction(db, STORE_DOSSIER, 'readonly').get(CLE_DOSSIER_COURANT));

    return resultat ?? null;
}

async function enregistrerDossier(db, handle) {
    await demande(transaction(db, STORE_DOSSIER, 'readwrite').put({
        id: CLE_DOSSIER_COURANT,
        handle,
        nom: handle.name,
        enregistreLe: Date.now(),
        actif: true,
    }));
    signalerChangement();
}

async function oublierDossier(db) {
    await demande(transaction(db, STORE_DOSSIER, 'readwrite').delete(CLE_DOSSIER_COURANT));
    signalerChangement();
}

// Vide le suivi des fichiers déjà traités, sans toucher à la configuration du dossier, pour qu'ils redeviennent importables.
async function viderFichiersTraites(db) {
    await demande(transaction(db, STORE_FICHIERS, 'readwrite').clear());
}

// Oublie seulement les fichiers cochés dans la liste du suivi, du plus récent au plus ancien.
async function listerFichiersTraites(db) {
    const tous = await demande(transaction(db, STORE_FICHIERS, 'readonly').getAll());

    return tous.sort((a, b) => b.traiteLe - a.traiteLe);
}

async function oublierFichiersTraites(db, cles) {
    const store = transaction(db, STORE_FICHIERS, 'readwrite');

    await Promise.all(cles.map((cle) => demande(store.delete(cle))));
}

// Active ou désactive l'import automatique de ce poste, un ancien enregistrement sans champ étant considéré actif.
function estActif(enregistrement) {
    return enregistrement !== null && enregistrement.actif !== false;
}

async function definirActif(db, actif) {
    const enregistrement = await dossierEnregistre(db);

    if (enregistrement === null) {
        return;
    }

    await demande(transaction(db, STORE_DOSSIER, 'readwrite').put({ ...enregistrement, actif }));
    signalerChangement();
}

// Prévient les autres onglets qu'une configuration a changé, pour qu'ils démarrent ou arrêtent l'import sans rechargement.
const CANAL = 'BroadcastChannel' in window ? new BroadcastChannel('gec-scan-watcher') : null;

function signalerChangement() {
    CANAL?.postMessage('configuration');
}

// Renvoie la fonction de désabonnement, appelée à la destruction du composant.
function surChangement(rappel) {
    CANAL?.addEventListener('message', rappel);

    return () => CANAL?.removeEventListener('message', rappel);
}

function cleFichier({ name, size, lastModified }) {
    return `${name}|${size}|${lastModified}`;
}

async function fichierTraite(db, cle) {
    const resultat = await demande(transaction(db, STORE_FICHIERS, 'readonly').get(cle));

    return resultat ?? null;
}

async function marquerFichierTraite(db, entree) {
    await demande(transaction(db, STORE_FICHIERS, 'readwrite').put(entree));
}

// Nettoie le suivi à l'ouverture, pour éviter qu'il grossisse sans fin.
async function purgerFichiersAnciens(db) {
    const store = transaction(db, STORE_FICHIERS, 'readwrite');
    const seuil = Date.now() - PURGE_APRES_JOURS * 24 * 60 * 60 * 1000;
    const tous = await demande(store.getAll());

    for (const entree of tous) {
        if (entree.traiteLe < seuil) {
            store.delete(entree.cle);
        }
    }
}

async function listerEntrees(handle) {
    const entrees = [];

    for await (const [nom, h] of handle.entries()) {
        if (h.kind !== 'file') {
            continue;
        }

        const extension = nom.split('.').pop()?.toLowerCase();

        if (!EXTENSIONS_ACCEPTEES.includes(extension)) {
            continue;
        }

        entrees.push({ nom, handle: h });
    }

    return entrees;
}

// Passe par un champ de fichier caché rempli par programme, car l'envoi direct n'atteint jamais le réseau.
function televerser(inputCache, file) {
    return new Promise((resolve, reject) => {
        let etabli = false;

        const nettoyer = () => {
            inputCache.removeEventListener('livewire-upload-finish', surFin);
            inputCache.removeEventListener('livewire-upload-error', surErreur);
        };

        const delai = setTimeout(() => {
            if (etabli) {
                return;
            }

            etabli = true;
            nettoyer();
            console.warn('[scan-watcher] televersement de', file.name, ': aucune réponse après 20s, abandon.');
            reject({ type: 'televersement_delai' });
        }, 20000);

        function surFin() {
            if (etabli) {
                return;
            }

            etabli = true;
            clearTimeout(delai);
            nettoyer();
            resolve();
        }

        function surErreur() {
            if (etabli) {
                return;
            }

            etabli = true;
            clearTimeout(delai);
            nettoyer();
            reject({ type: 'televersement' }); // Livewire ne transmet aucun détail exploitable de l'erreur.
        }

        inputCache.addEventListener('livewire-upload-finish', surFin);
        inputCache.addEventListener('livewire-upload-error', surErreur);

        const transfert = new DataTransfer();
        transfert.items.add(file);
        inputCache.files = transfert.files;
        inputCache.dispatchEvent(new Event('change', { bubbles: true }));
    });
}

// Retrouve le composant par son identifiant stable, car la référence Alpine devient inutilisable après une mise à jour de la page.
function creerBrouillon(wireId) {
    return new Promise((resolve, reject) => {
        let etabli = false;

        const delai = setTimeout(() => {
            if (etabli) {
                return;
            }

            etabli = true;
            reject({ type: 'numeriser_delai' });
        }, 20000);

        const wire = window.Livewire.find(wireId);

        if (!wire) {
            etabli = true;
            clearTimeout(delai);
            console.error('[scan-watcher] Livewire.find(wireId) : composant introuvable pour', wireId);
            reject({ type: 'numeriser', status: null, errors: null });
            return;
        }

        wire.numeriserAutomatique()
            .then((resultat) => {
                if (etabli) {
                    return;
                }

                etabli = true;
                clearTimeout(delai);
                resolve(resultat);
            })
            .catch((erreur) => {
                if (etabli) {
                    return;
                }

                etabli = true;
                clearTimeout(delai);
                reject({ type: 'numeriser', status: erreur?.status ?? null, errors: erreur?.errors ?? null });
            });
    });
}

// Donne le premier nom libre dans le dossier, avec un numéro en cas de collision.
async function nomLibre(dossier, base, extension) {
    for (let n = 1; ; n++) {
        const nom = n === 1 ? `${base}.${extension}` : `${base} (${n}).${extension}`;

        try {
            await dossier.getFileHandle(nom);
        } catch (erreur) {
            if (erreur.name === 'NotFoundError') {
                return nom;
            }

            throw erreur;
        }
    }
}

// Range un scan enregistré par année, mois et référence, en vérifiant la copie avant de supprimer l'original.
async function rangerFichier(dossier, entree, info) {
    let source;

    try {
        source = await dossier.getFileHandle(entree.nom);
    } catch {
        return { range: false, raison: 'introuvable' };
    }

    const fichier = await source.getFile();

    if (cleFichier(fichier) !== entree.cle) {
        return { range: false, raison: 'modifie' };
    }

    let cible = await dossier.getDirectoryHandle(DOSSIER_RANGEMENT, { create: true });

    for (const segment of [info.annee, info.mois]) {
        cible = await cible.getDirectoryHandle(segment, { create: true });
    }

    const extension = entree.nom.split('.').pop()?.toLowerCase() || 'pdf';
    const base = info.piece ? `${info.reference}-annexe-${info.brouillonId}` : info.reference;
    const nom = await nomLibre(cible, base, extension);
    const copie = await cible.getFileHandle(nom, { create: true });
    const ecriture = await copie.createWritable();

    await ecriture.write(fichier);
    await ecriture.close();

    if ((await copie.getFile()).size !== fichier.size) {
        await cible.removeEntry(nom);

        throw new Error(`Copie incomplète de ${entree.nom}`);
    }

    await dossier.removeEntry(entree.nom);

    return { range: true, chemin: `${DOSSIER_RANGEMENT}/${info.annee}/${info.mois}/${nom}` };
}

window.ScanWatcher = {
    estPriseEnCharge,
    rangerFichier,
    ouvrirDB,
    dossierEnregistre,
    enregistrerDossier,
    oublierDossier,
    viderFichiersTraites,
    listerFichiersTraites,
    oublierFichiersTraites,
    estActif,
    definirActif,
    surChangement,
    purgerFichiersAnciens,
    cleFichier,
    fichierTraite,
    marquerFichierTraite,
    listerEntrees,
    televerser,
    creerBrouillon,
};

// Enregistre le composant ici plutôt que dans la page, car les traductions contiennent des apostrophes, et même si Alpine tourne déjà.
const enregistrerSurveillanceDossier = () => {
    window.Alpine.data('surveillanceDossier', () => ({
        // Gère deux modes : la configuration, qui choisit et active le dossier, et l'exécution, qui importe sans configuration.
        mode: 'execution',
        etat: 'chargement',
        actif: false,
        permission: null,
        db: null,
        handle: null,
        nomDossier: '',
        totalImportes: 0,
        totalRejetes: 0,
        // Garde l'état actuel de chaque fichier détecté dans le dossier, dès sa détection.
        journal: {},
        messageErreur: '',
        // Garde le message de confirmation après une réinitialisation, distinct des erreurs.
        messageConfirmation: '',
        // Garde les fichiers déjà traités de ce poste et ceux cochés pour redevenir importables.
        fichiersTraites: [],
        selectionFichiers: [],
        messages: {},
        intervalId: null,
        desabonner: null,
        enCoursDeTraitement: false,
        tailleVues: {},
        // Indique si le rangement des scans est actif, ou si l'écriture n'a pas encore été accordée.
        rangement: null,
        rangementEnCours: false,
        totalRanges: 0,
        surEnregistrement: null,
        // Garde l'identifiant stable du composant, capturé une seule fois.
        wireId: null,

        async init() {
            this.messages = { ...this.$el.dataset };
            this.mode = this.$el.dataset.mode === 'config' ? 'config' : 'execution';

            if (this.mode === 'execution') {
                this.wireId = this.$wire.$id;
            }

            if (!window.ScanWatcher.estPriseEnCharge()) {
                this.etat = 'non_pris_en_charge';
                return;
            }

            this.db = await window.ScanWatcher.ouvrirDB();
            await window.ScanWatcher.purgerFichiersAnciens(this.db);

            await this.charger();

            // Applique sans rechargement une configuration changée dans un autre onglet.
            this.desabonner = window.ScanWatcher.surChangement(() => this.charger());

            // Range sur le poste le scan d'un courrier qui vient d'être enregistré.
            if (this.mode === 'execution') {
                this.surEnregistrement = () => this.rangerScans();
                window.addEventListener('courrier-enregistre', this.surEnregistrement);
            }
        },

        // Arrête le sondage du dossier quand le composant est détruit par la navigation.
        destroy() {
            this.arreterBoucle();
            this.desabonner?.();

            if (this.surEnregistrement) {
                window.removeEventListener('courrier-enregistre', this.surEnregistrement);
            }
        },

        // Relit la configuration de ce poste et en déduit l'état affiché.
        async charger() {
            this.messageConfirmation = '';

            const enregistre = await window.ScanWatcher.dossierEnregistre(this.db);

            this.handle = enregistre?.handle ?? null;
            this.nomDossier = enregistre?.nom ?? '';
            this.actif = window.ScanWatcher.estActif(enregistre);

            if (this.mode === 'config') {
                this.permission = this.handle ? await this.handle.queryPermission({ mode: 'read' }) : null;
                this.etat = this.handle ? 'configure' : 'a_choisir';
                await this.chargerFichiersTraites();

                return;
            }

            this.arreterBoucle();

            if (!this.handle || !this.actif) {
                this.etat = 'non_configure';

                return;
            }

            // Reprend automatiquement sans clic quand l'autorisation est déjà accordée, sinon demande un clic.
            const permission = await this.handle.queryPermission({ mode: 'read' });

            if (permission === 'granted') {
                this.demarrer();
            } else {
                this.etat = 'a_reprendre';
            }
        },

        // ===== Mode configuration =====

        async choisirDossier() {
            try {
                // Demande la lecture et l'écriture, pour ranger les scans enregistrés.
                const handle = await window.showDirectoryPicker({ mode: 'readwrite' });

                await window.ScanWatcher.enregistrerDossier(this.db, handle);
                await this.charger();
            } catch (erreur) {
                // Ignore la fermeture du sélecteur sans choix, qui n'est pas une vraie erreur.
                if (erreur.name !== 'AbortError') {
                    this.messageErreur = this.messages.msgErreurAcces;
                }
            }
        },

        async activer() {
            this.messageErreur = '';

            if (!(await this.autoriserAcces())) {
                return;
            }

            await window.ScanWatcher.definirActif(this.db, true);
            await this.charger();
        },

        async desactiver() {
            await window.ScanWatcher.definirActif(this.db, false);
            await this.charger();
        },

        async oublier() {
            await window.ScanWatcher.oublierDossier(this.db);
            await this.charger();
        },

        // Efface le message de confirmation au prochain changement d'état, pour ne pas le laisser obsolète.
        async reinitialiserFichiersTraites() {
            await window.ScanWatcher.viderFichiersTraites(this.db);
            await this.chargerFichiersTraites();
            this.messageConfirmation = this.messages.msgFichiersReinitialises;
        },

        // Permet de choisir les fichiers à rendre importables.
        async chargerFichiersTraites() {
            this.fichiersTraites = this.db ? await window.ScanWatcher.listerFichiersTraites(this.db) : [];
            this.selectionFichiers = [];
        },

        toutSelectionner(coche) {
            this.selectionFichiers = coche ? this.fichiersTraites.map((f) => f.cle) : [];
        },

        async reimporterSelection() {
            const nombre = this.selectionFichiers.length;

            if (nombre === 0) {
                return;
            }

            await window.ScanWatcher.oublierFichiersTraites(this.db, this.selectionFichiers);
            await this.chargerFichiersTraites();
            this.messageConfirmation = this.messages.msgSelectionReinitialisee.replace(':n', nombre);
        },

        dateTraitement(horodatage) {
            return new Date(horodatage).toLocaleString('fr-FR', { day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit' });
        },

        // Demande l'autorisation depuis un clic, en lecture et écriture, la lecture seule suffisant à l'import.
        async autoriserAcces() {
            let permission = await this.handle.queryPermission({ mode: 'readwrite' });

            if (permission !== 'granted') {
                permission = await this.handle.requestPermission({ mode: 'readwrite' });
            }

            if (permission !== 'granted') {
                permission = await this.handle.queryPermission({ mode: 'read' });
            }

            this.permission = permission;

            if (permission !== 'granted') {
                this.messageErreur = this.messages.msgAccesRefuse;

                return false;
            }

            return true;
        },

        // ===== Mode exécution =====

        // Permet de réautoriser l'accès d'un clic quand la reprise silencieuse a échoué.
        async reprendre() {
            if (!(await this.autoriserAcces())) {
                this.etat = 'en_pause_erreur';

                return;
            }

            this.demarrer();
        },

        demarrer() {
            this.arreterBoucle();
            this.etat = 'en_surveillance';
            this.cycleDeSurveillance();
            this.intervalId = setInterval(() => this.cycleDeSurveillance(), 4000);
            // Rattrape les scans enregistrés depuis le dernier passage, même par un collègue.
            this.rangerScans();
        },

        // ===== Rangement des scans enregistrés =====

        // Demande au serveur quel courrier chaque scan est devenu, puis range les fichiers, au démarrage et après chaque enregistrement.
        async rangerScans() {
            if (this.mode !== 'execution' || !this.handle || this.rangementEnCours) {
                return;
            }

            const permission = await this.handle.queryPermission({ mode: 'readwrite' });
            this.rangement = permission === 'granted' ? 'actif' : 'a_autoriser';

            if (permission !== 'granted') {
                return;
            }

            this.rangementEnCours = true;

            try {
                const enAttente = (await window.ScanWatcher.listerFichiersTraites(this.db))
                    .filter((entree) => entree.brouillonId && !entree.rangeLe);

                if (!enAttente.length) {
                    return;
                }

                const wire = window.Livewire.find(this.wireId);
                const infos = wire ? await wire.infosRangement(enAttente.map((entree) => entree.brouillonId)) : [];

                for (const info of infos ?? []) {
                    const entree = enAttente.find((e) => e.brouillonId === info.brouillonId);

                    if (!entree) {
                        continue;
                    }

                    const resultat = await window.ScanWatcher.rangerFichier(this.handle, entree, info);

                    // Marque le scan dans tous les cas pour ne jamais réessayer sans fin.
                    await window.ScanWatcher.marquerFichierTraite(this.db, {
                        ...entree,
                        rangeLe: Date.now(),
                        rangeVers: resultat.chemin ?? null,
                        raisonRangement: resultat.raison ?? null,
                    });

                    if (resultat.range) {
                        this.totalRanges++;
                    }
                }
            } catch (erreur) {
                console.error('[scan-watcher] rangement des scans', erreur);
            } finally {
                this.rangementEnCours = false;
            }
        },

        // Demande à Chrome l'autorisation de modifier les fichiers du dossier.
        async autoriserRangement() {
            const permission = await this.handle.requestPermission({ mode: 'readwrite' });
            this.rangement = permission === 'granted' ? 'actif' : 'a_autoriser';

            if (permission === 'granted') {
                await this.rangerScans();
            }
        },

        arreterBoucle() {
            clearInterval(this.intervalId);
            this.intervalId = null;
        },

        majJournal(nom, statut, raison = null) {
            this.journal = { ...this.journal, [nom]: { statut, raison } };
        },

        async cycleDeSurveillance() {
            if (this.enCoursDeTraitement) {
                return;
            }

            this.enCoursDeTraitement = true;

            try {
                const entrees = await window.ScanWatcher.listerEntrees(this.handle);
                const nomsVus = new Set(entrees.map((e) => e.nom));

                for (const nom of Object.keys(this.tailleVues)) {
                    if (!nomsVus.has(nom)) {
                        delete this.tailleVues[nom];
                    }
                }

                // Affiche tout de suite chaque fichier détecté, avant la vérification de stabilité.
                for (const entree of entrees) {
                    if (!(entree.nom in this.journal)) {
                        this.majJournal(entree.nom, 'en_attente');
                    }
                }

                // Traite un fichier à la fois, le document étant une propriété unique côté serveur.
                for (const entree of entrees) {
                    await this.traiterEntree(entree);
                }
            } catch (erreur) {
                // Attrape l'erreur, qui serait sinon un rejet silencieux.
                console.error('[scan-watcher] erreur dans le cycle de surveillance :', erreur);
            } finally {
                this.enCoursDeTraitement = false;
            }
        },

        // Ne retient un fichier que si sa taille est identique sur deux cycles, pour ne pas envoyer un PDF encore en écriture.
        async traiterEntree(entree) {
            const fichier = await entree.handle.getFile();
            const cle = window.ScanWatcher.cleFichier(fichier);

            // Écarte un fichier déjà traité lors d'un chargement précédent.
            const connu = await window.ScanWatcher.fichierTraite(this.db, cle);

            if (connu) {
                this.majJournal(fichier.name, connu.statut, connu.raison);
                delete this.tailleVues[fichier.name];

                return;
            }

            const vu = this.tailleVues[fichier.name];

            if (!vu || vu.taille !== fichier.size) {
                this.tailleVues[fichier.name] = { taille: fichier.size, vues: 1 };
                this.majJournal(fichier.name, 'en_attente');

                return;
            }

            this.tailleVues[fichier.name].vues++;

            if (this.tailleVues[fichier.name].vues < 2) {
                this.majJournal(fichier.name, 'en_attente');

                return;
            }

            // Utilise un identifiant plutôt qu'une référence, qui restait indéfinie.
            const inputCache = document.getElementById('scan-watcher-entree-cachee');

            // Verrouille entre onglets pour ne pas envoyer deux fois le même scan, avec l'API native des verrous du navigateur.
            await navigator.locks.request(`gec-scan-watcher:${cle}`, async () => {
                // Revérifie à l'intérieur du verrou, un autre onglet ayant pu traiter le fichier entre-temps.
                if (await window.ScanWatcher.fichierTraite(this.db, cle)) {
                    return;
                }

                try {
                    await window.ScanWatcher.televerser(inputCache, fichier);
                    const resultat = await window.ScanWatcher.creerBrouillon(this.wireId);

                    // Lit le scan dans ce navigateur (sans attendre la fin) quand le serveur l'a laissé « en cours » pour lui.
                    if (resultat.ocrNavigateur && window.GecOcr) {
                        window.GecOcr.lireEtEnvoyer(fichier, resultat.brouillonId);
                    }

                    await window.ScanWatcher.marquerFichierTraite(this.db, {
                        cle, nom: fichier.name, statut: 'importe',
                        brouillonId: resultat.brouillonId, raison: null, traiteLe: Date.now(),
                    });

                    this.totalImportes++;
                    this.majJournal(fichier.name, 'importe');
                    delete this.tailleVues[fichier.name];
                } catch (erreur) {
                    await this.gererEchec(fichier, cle, erreur);
                }
            });
        },

        async gererEchec(fichier, cle, erreur) {
            if (erreur.status === 403) {
                // Met en pause plutôt que de marteler le serveur, quand les droits sont perdus.
                this.etat = 'en_pause_erreur';
                this.messageErreur = this.messages.msgDroitsPerdus;
                this.arreterBoucle();

                return;
            }

            if (erreur.status === 422) {
                // Marque comme traité un fichier réellement invalide, pour ne jamais le retenter en boucle.
                const raison = Object.values(erreur.errors?.document ?? {}).flat().join(' ');

                await window.ScanWatcher.marquerFichierTraite(this.db, {
                    cle, nom: fichier.name, statut: 'rejete',
                    brouillonId: null, raison, traiteLe: Date.now(),
                });

                this.totalRejetes++;
                this.majJournal(fichier.name, 'rejete', raison);
                delete this.tailleVues[fichier.name];

                return;
            }

            // Retente au cycle suivant après une panne réseau ou un échec opaque, en journalisant l'erreur.
            console.error('[scan-watcher]', fichier.name, ': échec, nouvel essai au prochain cycle -', erreur);
            this.majJournal(fichier.name, 'erreur_temporaire', this.messages.msgErreurTemporaire);
        },
    }));
};

if (window.Alpine) {
    enregistrerSurveillanceDossier();
} else {
    document.addEventListener('alpine:init', enregistrerSurveillanceDossier);
}
