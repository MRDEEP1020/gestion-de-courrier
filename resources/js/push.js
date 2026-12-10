// Notifications push (PWA) : toujours actives. Chaque navigateur autorisé s'abonne tout seul pour la personne connectée ;
// sinon, un bandeau en haut de la page (comme WhatsApp Web) l'invite à les activer. Carte d'état dans Paramètres › Notifications.

import { traduire } from './traduire';

const pushDisponible =() => 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;
const cleVapid = () => document.querySelector('meta[name="gec-push-cle"]')?.content || '';

async function appeler(methode, url, corps) {
    const reponse = await fetch(url, {
        method: methode,
        headers: {
            'Content-Type': 'application/json',
            Accept: 'application/json',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
        },
        credentials: 'same-origin',
        body: JSON.stringify(corps),
    });

    if (!reponse.ok) {
        const messages = {
            419: 'Session expirée : rechargez la page puis réessayez.',
            422: 'Le serveur a refusé l\'abonnement de ce navigateur.',
            401: 'Vous n\'êtes plus connecté : reconnectez-vous.',
        };
        throw new Error(traduire(messages[reponse.status] || 'Erreur du serveur (HTTP :code).', { code: reponse.status }));
    }

    return reponse.json();
}

// La clé VAPID est en base64 « url » ; le navigateur l'attend en octets.
function cleEnOctets(base64) {
    const complement = '='.repeat((4 - (base64.length % 4)) % 4);
    const brut = atob((base64 + complement).replace(/-/g, '+').replace(/_/g, '/'));

    return Uint8Array.from(brut, (c) => c.charCodeAt(0));
}

// Abonne ce navigateur pour la personne connectée (permission déjà accordée).
async function abonner() {
    const reg = await navigator.serviceWorker.register('/sw.js', { scope: '/' });
    await navigator.serviceWorker.ready;
    const abonnement = (await reg.pushManager.getSubscription()) || await reg.pushManager.subscribe({
        userVisibleOnly: true,
        applicationServerKey: cleEnOctets(cleVapid()),
    });
    const encodages = window.PushManager.supportedContentEncodings || ['aesgcm'];

    await appeler('POST', '/push/abonnement', {
        ...abonnement.toJSON(),
        encodage: encodages.includes('aes128gcm') ? 'aes128gcm' : 'aesgcm',
    });

    return abonnement;
}

// Prévient les composants (bandeau, carte des paramètres) que l'état a changé.
const signaler = () => window.dispatchEvent(new CustomEvent('gec-push-change'));

// À chaque chargement de page connectée :
// 1. retire l'abonnement s'il appartient à une autre personne (poste partagé) ;
// 2. navigateur déjà autorisé : abonne l'appareil pour la personne connectée, sans rien demander.
async function verifierAuChargement() {
    if (!pushDisponible() || !cleVapid()) {
        return;
    }

    try {
        const reg = await navigator.serviceWorker.register('/sw.js', { scope: '/' });
        let abonnement = await reg.pushManager.getSubscription();

        if (abonnement) {
            const { actif } = await appeler('POST', '/push/verifier', { endpoint: abonnement.endpoint });

            if (!actif) {
                await abonnement.unsubscribe();
                abonnement = null;
            }
        }

        if (!abonnement && Notification.permission === 'granted') {
            await abonner();
        }
    } catch (e) {
        // Le push est un plus : une erreur ici ne doit jamais gêner la page.
    }

    signaler();
}

// Demande l'autorisation du navigateur (après un clic) puis abonne l'appareil. Renvoie la permission obtenue.
async function autoriser() {
    const permission = await Notification.requestPermission();

    if (permission === 'granted') {
        await abonner();
    }

    signaler();

    return permission;
}

// Bandeau en haut de la page, comme WhatsApp Web, tant que ce navigateur n'a pas autorisé les notifications.
// États : proposition (lien « Activer »), attente (le navigateur n'a pas montré sa fenêtre : demande « discrète »
// d'Edge ou de Chrome, signalée par une cloche barrée près de l'adresse), bloque (notifications refusées pour GEC).
// La croix le masque jusqu'à la prochaine session.
function composantBanniere() {
    return {
        visible: false,
        enCours: false,
        etat: 'proposition',

        init() {
            this.evaluer();
            window.addEventListener('gec-push-change', () => this.evaluer());

            // Autorisation donnée plus tard depuis la cloche ou le cadenas de la barre d'adresse : abonne aussitôt.
            navigator.permissions?.query({ name: 'notifications' }).then((statut) => {
                statut.addEventListener('change', async () => {
                    if (Notification.permission === 'granted') {
                        try {
                            await abonner();
                        } catch (e) {
                            // L'abonnement sera retenté au prochain chargement de page.
                        }

                        this.visible = false;
                        signaler();
                    } else if (Notification.permission === 'denied') {
                        this.etat = 'bloque';
                        this.visible = true;
                    }
                });
            }).catch(() => {});
        },

        evaluer() {
            // Une demande en cours ou un message d'aide déjà affiché restent à l'écran.
            if (this.enCours || (this.visible && this.etat === 'attente')) {
                return;
            }

            let plusTard = false;

            try {
                plusTard = sessionStorage.getItem('gec-push-plus-tard') === '1';
            } catch (e) {
                // Stockage indisponible (navigation privée) : on affiche simplement le bandeau.
            }

            if (plusTard || !pushDisponible() || !cleVapid() || Notification.permission === 'granted') {
                this.visible = false;

                return;
            }

            this.etat = Notification.permission === 'denied' ? 'bloque' : 'proposition';
            this.visible = true;
        },

        async autoriser() {
            this.enCours = true;

            // Pas de réponse rapide : le navigateur a sans doute mis sa demande en attente sans l'afficher.
            const minuteur = setTimeout(() => {
                if (this.enCours) {
                    this.etat = 'attente';
                }
            }, 1500);
            let permission = 'default';

            try {
                permission = await autoriser();
            } catch (e) {
                permission = Notification.permission;
            }

            clearTimeout(minuteur);
            this.enCours = false;

            if (permission === 'granted') {
                this.visible = false;

                return;
            }

            this.etat = permission === 'denied' ? 'bloque' : 'attente';
        },

        plusTard() {
            this.visible = false;

            try {
                sessionStorage.setItem('gec-push-plus-tard', '1');
            } catch (e) {
                // Sans stockage, le bandeau reviendra à la prochaine page.
            }
        },
    };
}

// Carte de Paramètres › Notifications : état de l'appareil, bouton « Autoriser » si besoin, essai.
// États : non_supporte, refuse, a_autoriser, actif, chargement.
function composantPush() {
    return {
        etat: 'chargement',
        erreur: '',

        init() {
            this.evaluer();
            window.addEventListener('gec-push-change', () => this.evaluer());
        },

        async evaluer() {
            if (!pushDisponible()) {
                this.etat = 'non_supporte';

                return;
            }

            if (Notification.permission === 'denied') {
                this.etat = 'refuse';

                return;
            }

            if (Notification.permission === 'default') {
                this.etat = 'a_autoriser';

                return;
            }

            // Ne se fie pas au seul navigateur : « actif » seulement si le serveur a bien l'abonnement.
            try {
                const reg = await navigator.serviceWorker.getRegistration('/');
                const abonnement = reg ? await reg.pushManager.getSubscription() : null;
                const { actif } = abonnement
                    ? await appeler('POST', '/push/verifier', { endpoint: abonnement.endpoint })
                    : { actif: false };

                // Autorisé mais pas encore abonné (premier passage) : l'abonnement se fait maintenant.
                if (!actif) {
                    await abonner();
                }

                this.etat = 'actif';
            } catch (e) {
                this.erreur = e.message || String(e);
                this.etat = 'a_autoriser';
            }
        },

        async autoriser() {
            this.erreur = '';
            this.etat = 'chargement';

            try {
                await autoriser();
            } catch (e) {
                this.erreur = e.name === 'AbortError' || e.name === 'NotAllowedError'
                    ? 'Le navigateur n\'a pas pu s\'inscrire au service push (' + e.message + ').'
                    : (e.message || String(e));
            }

            await this.evaluer();
        },
    };
}

// Dialogue avec le service worker au clic sur une notification :
// - il demande si cette fenêtre est l'application installée, pour l'ouvrir de préférence à un onglet du navigateur ;
// - il demande d'ouvrir une adresse de GEC quand il ne peut pas naviguer lui-même cette fenêtre.
if ('serviceWorker' in navigator) {
    navigator.serviceWorker.addEventListener('message', (e) => {
        if (e.data?.type === 'gec-mode-affichage') {
            const application = ['standalone', 'window-controls-overlay', 'minimal-ui', 'fullscreen']
                .some((mode) => window.matchMedia(`(display-mode: ${mode})`).matches);

            e.ports[0]?.postMessage({ application });
        } else if (e.data?.type === 'gec-ouvrir' && typeof e.data.url === 'string') {
            const adresse = new URL(e.data.url, window.location.origin);

            if (adresse.origin === window.location.origin) {
                window.location.href = adresse.href;
            }
        }
    });
    navigator.serviceWorker.startMessages?.();
}

// Enregistre les composants même si Alpine a déjà démarré (navigation wire:navigate).
const enregistrer = () => {
    window.Alpine.data('gecPush', composantPush);
    window.Alpine.data('gecPushBanniere', composantBanniere);
};
window.Alpine ? enregistrer() : document.addEventListener('alpine:init', enregistrer);

document.readyState === 'loading' ? document.addEventListener('DOMContentLoaded', verifierAuChargement) : verifierAuChargement();
