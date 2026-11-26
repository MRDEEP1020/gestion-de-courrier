// Service worker de GEC : affiche les notifications push, même onglet fermé, et ouvre le courrier au clic.
// Aucune mise en cache des pages : les données du courrier ne doivent jamais rester sur le poste.

self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (event) => event.waitUntil(self.clients.claim()));

self.addEventListener('push', (event) => {
    let donnees = {};

    try {
        donnees = event.data ? event.data.json() : {};
    } catch (e) {
        donnees = { title: 'GEC', body: event.data ? event.data.text() : '' };
    }

    const extra = donnees.data || {};

    event.waitUntil(self.registration.showNotification(donnees.title || 'GEC', {
        body: donnees.body || '',
        icon: donnees.icon || '/apple-touch-icon.png?v=nsia',
        // Silhouette blanche sur fond transparent : Android n'utilise que la transparence du badge.
        badge: donnees.badge || '/icons/badge-96.png',
        lang: donnees.lang || 'fr',
        tag: donnees.tag,
        renotify: Boolean(donnees.tag),
        // Une alerte urgente (retard, relance) reste affichée jusqu'à ce qu'on clique.
        requireInteraction: Boolean(donnees.requireInteraction),
        // Boutons « Ouvrir » et « Toutes les notifications ».
        actions: Array.isArray(donnees.actions) ? donnees.actions : [],
        timestamp: extra.horodatage || Date.now(),
        data: { url: extra.url || '/notifications', toutes: extra.toutes || '/notifications' },
    }));
});

// Demande à une fenêtre GEC si elle est l'application installée (et non un onglet du navigateur) ; sans réponse, non.
function estFenetreApplication(fenetre) {
    return new Promise((resoudre) => {
        const canal = new MessageChannel();
        const minuteur = setTimeout(() => resoudre(false), 400);

        canal.port1.onmessage = (e) => {
            clearTimeout(minuteur);
            resoudre(Boolean(e.data && e.data.application));
        };

        try {
            fenetre.postMessage({ type: 'gec-mode-affichage' }, [canal.port2]);
        } catch (e) {
            clearTimeout(minuteur);
            resoudre(false);
        }
    });
}

// Ouvre le courrier (clic ou bouton « Ouvrir ») ou la liste des notifications :
// dans l'application GEC installée si elle est ouverte, sinon dans un onglet GEC déjà ouvert, sinon dans une nouvelle fenêtre
// (qui s'ouvre dans l'application si Chrome l'autorise à « ouvrir les liens pris en charge »).
self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    const donnees = event.notification.data || {};
    const cible = event.action === 'toutes' ? donnees.toutes : donnees.url;
    const url = new URL(cible || '/notifications', self.location.origin).href;

    event.waitUntil((async () => {
        const fenetres = (await self.clients.matchAll({ type: 'window', includeUncontrolled: true }))
            .filter((f) => new URL(f.url).origin === self.location.origin);
        const applications = await Promise.all(fenetres.map(estFenetreApplication));
        const fenetre = fenetres.find((f, i) => applications[i]) || fenetres[0];

        if (!fenetre) {
            return self.clients.openWindow(url);
        }

        // Une fenêtre que ce service worker ne contrôle pas ne peut pas être naviguée d'ici : elle change d'adresse elle-même.
        const naviguee = await fenetre.navigate(url).catch(() => null);

        if (!naviguee) {
            fenetre.postMessage({ type: 'gec-ouvrir', url });
        }

        return (naviguee || fenetre).focus();
    })());
});
