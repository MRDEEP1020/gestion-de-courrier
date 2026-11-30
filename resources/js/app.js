/** Echo permet de s'abonner aux canaux et d'écouter les événements diffusés par Laravel, pour du temps réel. */

import './echo';
import './push';
import './envoi';
import './onglet-unique';
import './ocr-navigateur';

// Écran plein page au premier chargement ; ensuite des squelettes de chargement (page entière ou composant qui se recharge).
(() => {
    const ecran = () => document.getElementById('chargement-page');
    const cacher = () => ecran()?.classList.remove('est-visible');
    const debut = performance.now();
    let minuteurNavigation = null;

    const finDeChargement = () => setTimeout(cacher, Math.max(0, 350 - (performance.now() - debut)));
    document.readyState === 'complete' ? finDeChargement() : window.addEventListener('load', finDeChargement, { once: true });

    // Demande du 2026-11-27 : des squelettes de chargement partout. L'écran plein page ne reste que pour le premier chargement ;
    // un changement de page montre le squelette de la page (le menu reste visible) et une action Livewire lente
    // transforme en squelette le composant qui se recharge.
    const squeletteDePage = () => document.getElementById('squelette-page');

    // Montre le squelette de la page si la suivante tarde plus de 80 ms.
    document.addEventListener('livewire:navigate', () => {
        clearTimeout(minuteurNavigation);
        minuteurNavigation = setTimeout(() => squeletteDePage()?.classList.remove('hidden'), 80);
    });
    document.addEventListener('livewire:navigated', () => {
        clearTimeout(minuteurNavigation);
        // La nouvelle page arrive avec son propre squelette caché ; le filet couvre une page sans ce squelette.
        squeletteDePage()?.classList.add('hidden');
        cacher();
    });

    // Méthodes appelées par le temps réel ou un rafraîchissement automatique, jamais par un geste : pas de squelette pour elles.
    const methodesSilencieuses = new Set([
        '$refresh', 'actualiserEnDirect', 'brouillonOcrTermine', 'classementPropose', 'notificationRecue',
        'ocrTermine', 'rafraichir', 'rafraichirNotifications', 'statutChange',
    ]);
    const attenteEnCours = new WeakMap();

    // Transforme le composant en squelette si sa requête dépasse 100 ms, et le rend dès la réponse.
    document.addEventListener('livewire:init', () => {
        window.Livewire.hook('commit', ({ component, commit, succeed, fail }) => {
            const racine = component?.el;
            const appels = commit?.calls ?? [];
            const silencieux = appels.length > 0
                && appels.every((appel) => methodesSilencieuses.has(appel.method))
                && Object.keys(commit?.updates ?? {}).length === 0;

            if (!racine || silencieux || racine.hasAttribute('data-sans-squelette')) return;

            const etat = attenteEnCours.get(racine) ?? { requetes: 0, minuteur: null };
            attenteEnCours.set(racine, etat);
            etat.requetes++;
            clearTimeout(etat.minuteur);
            etat.minuteur = setTimeout(() => racine.classList.add('squelette-actif'), 100);

            const terminer = () => {
                if (--etat.requetes <= 0) {
                    etat.requetes = 0;
                    clearTimeout(etat.minuteur);
                    racine.classList.remove('squelette-actif');
                }
            };
            succeed(terminer);
            fail(terminer);
        });
    });
})();

// Affiche le compte à rebours du chronomètre dans le navigateur, recalé sur l'heure du serveur.
document.addEventListener('alpine:init', () => {
    window.Alpine.data('chronometre', () => ({
        etat: 'ok', // ok | risque | retard | fige | fige_retard
        affichage: '',
        libelle: '',
        progression: 0,
        intervalle: null,

        // Relit les attributs de l'élément à chaque tic, pour qu'aucun état ne soit partagé entre deux chronomètres.
        init() {
            this.textes = this.$el.dataset;
            this.decalage = Number(this.$el.dataset.maintenant) - Date.now();

            this.calculer();

            if (! Number(this.$el.dataset.arret)) {
                this.intervalle = setInterval(() => this.calculer(), 1000);
            }
        },

        destroy() {
            clearInterval(this.intervalle);
        },

        calculer() {
            const d = this.$el.dataset;
            const debut = Number(d.debut) || null;
            const fin = Number(d.fin);
            const arret = Number(d.arret) || null;
            const maintenant = arret ?? (Date.now() + this.decalage);
            const total = debut ? Math.max(fin - debut, 1) : null;

            if (arret) {
                const enRetard = arret > fin;
                this.etat = enRetard ? 'fige_retard' : 'fige';
                this.libelle = enRetard ? this.textes.labelTraiteRetard : this.textes.labelTraite;
                // Affiche le vrai dépassement de l'échéance quand le courrier est en retard, et non la durée totale.
                this.affichage = this.formater(enRetard ? arret - fin : (debut ? arret - debut : 0));
                this.progression = 100;

                return;
            }

            const restant = fin - maintenant;

            if (restant < 0) {
                this.etat = 'retard';
                this.libelle = this.textes.labelRetard;
                this.affichage = this.formater(-restant);
                this.progression = 100;

                return;
            }

            // Passe « à risque » dans les dernières 24 heures, ou le dernier quart d'un délai court.
            this.etat = restant <= Math.min(24 * 3600 * 1000, (total ?? Infinity) / 4) ? 'risque' : 'ok';
            this.libelle = this.textes.labelRestant;
            this.affichage = this.formater(restant);
            this.progression = total ? Math.min(100, Math.max(0, ((total - restant) / total) * 100)) : 0;
        },

        // Affiche les jours seulement s'il y en a, par exemple « 2 j 04:12:33 ».
        formater(ms) {
            const s = Math.floor(ms / 1000);
            const jours = Math.floor(s / 86400);
            const hms = [Math.floor((s % 86400) / 3600), Math.floor((s % 3600) / 60), s % 60]
                .map((n) => String(n).padStart(2, '0'))
                .join(':');

            return jours > 0 ? `${jours} ${this.textes.jour} ${hms}` : hms;
        },
    }));

    // Garde le squelette de chargement affiché un minimum de temps, pour qu'on le voie même sur une requête très rapide.
    window.Alpine.data('squeletteMinimum', (dureeMinimaleMs = 400) => ({
        visible: false,
        _debutVisible: 0,
        _minuteur: null,
        _observateur: null,

        init() {
            const sentinelle = this.$refs.sentinelle;

            this._observateur = new MutationObserver(() => this.synchroniser(sentinelle));
            this._observateur.observe(sentinelle, { attributes: true, attributeFilter: ['class'] });

            this.synchroniser(sentinelle);
        },

        destroy() {
            this._observateur?.disconnect();
            clearTimeout(this._minuteur);
        },

        synchroniser(sentinelle) {
            // Ne montre plus les squelettes, remplacés par l'écran de chargement plein page.
            return;

            // eslint-disable-next-line no-unreachable
            const enCours = !sentinelle.classList.contains('hidden');

            clearTimeout(this._minuteur);

            if (enCours) {
                if (!this.visible) {
                    this.visible = true;
                    this._debutVisible = performance.now();
                }

                return;
            }

            if (!this.visible) {
                return;
            }

            const ecoule = performance.now() - this._debutVisible;
            const restant = Math.max(0, dureeMinimaleMs - ecoule);

            this._minuteur = setTimeout(() => { this.visible = false; }, restant);
        },
    }));

    // Affiche le minuteur des rappels de retard avec deux roues, jours et heures, de 1 heure à 10 jours.
    window.Alpine.data('roueIntervalle', (jours, heures, textes) => ({
        jours,
        heures,
        applique: { jours, heures },
        textes,
        hauteurLigne: 48,
        maximum: { jours: 10, heures: 23 },
        _bornes: null,
        _observateur: null,

        // Place les roues à chaque ouverture de la fenêtre, depuis l'intervalle appliqué.
        init() {
            this._observateur = new IntersectionObserver((entrees) => {
                if (entrees.some((entree) => entree.isIntersecting)) this.reprendre();
            });
            this._observateur.observe(this.$el);
        },

        destroy() {
            this._observateur?.disconnect();
            clearTimeout(this._bornes);
        },

        reprendre() {
            clearTimeout(this._bornes);
            this.jours = this.applique.jours;
            this.heures = this.applique.heures;
            this.placer('jours', false);
            this.placer('heures', false);
        },

        // Affiche la durée en toutes lettres pendant que les roues tournent.
        get libelle() {
            const morceau = (n, un, plusieurs) => (n > 1 ? plusieurs : un).replace(':count', n);

            return [
                this.jours > 0 ? morceau(this.jours, this.textes.jour, this.textes.jours) : null,
                this.heures > 0 ? morceau(this.heures, this.textes.heure, this.textes.heures) : null,
            ].filter(Boolean).join(' ') || morceau(1, this.textes.heure, this.textes.heures);
        },

        placer(roue, doux = true) {
            this.$refs[roue].scrollTo({ top: this[roue] * this.hauteurLigne, behavior: doux ? 'smooth' : 'instant' });
        },

        // Prend la ligne arrêtée au centre comme valeur à la fin du défilement.
        lire(roue) {
            this.fixer(roue, Math.round(this.$refs[roue].scrollTop / this.hauteurLigne), false);
        },

        pas(roue, sens) {
            this.fixer(roue, this[roue] + sens, true);
        },

        fixer(roue, valeur, replacer) {
            valeur = Math.max(0, Math.min(this.maximum[roue], valeur));

            if (valeur === this[roue]) {
                if (replacer) this.placer(roue);

                return;
            }

            this[roue] = valeur;

            if (replacer) this.placer(roue);

            clearTimeout(this._bornes);
            this._bornes = setTimeout(() => this.borner(), 400);
        },

        // Applique les bornes une fois les deux roues arrêtées.
        borner() {
            if (this.jours === 0 && this.heures === 0) {
                this.heures = 1;
                this.placer('heures');
            }

            if (this.jours === 10 && this.heures > 0) {
                this.heures = 0;
                this.placer('heures');
            }
        },

        enregistrer() {
            clearTimeout(this._bornes);
            this.borner();
            this.$wire.definirRelance(this.jours, this.heures);
        },

        // Reçoit l'intervalle appliqué du serveur après un enregistrement.
        replacer({ jours, heures }) {
            this.applique = { jours, heures };
        },
    }));
});
