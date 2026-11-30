// Un lien d'e-mail ouvert pendant qu'on est déjà connecté s'affiche dans l'onglet GEC déjà ouvert, sans multiplier les onglets.
// Le nouvel onglet (adresse repérée par ?depuis=lien) demande aux autres onglets GEC connectés lequel a servi en dernier,
// lui passe l'adresse du courrier, puis tente de se fermer. Sans autre onglet, il reste ouvert et affiche le courrier.

if ('BroadcastChannel' in window) {
    const canal = new BroadcastChannel('gec-onglets');
    const monId = (window.crypto?.randomUUID?.() ?? String(Math.random())).toString();
    const connecte = () => document.body?.hasAttribute('data-gec-connecte');
    let derniereActivite = Date.now();

    const actif = () => { derniereActivite = Date.now(); };
    ['focus', 'pointerdown', 'keydown'].forEach((evenement) => window.addEventListener(evenement, actif, { passive: true }));
    document.addEventListener('visibilitychange', () => { if (!document.hidden) actif(); });

    // Côté onglet déjà ouvert : répond présent, puis navigue quand on le choisit.
    canal.onmessage = (e) => {
        const message = e.data || {};

        if (message.type === 'demande' && connecte()) {
            canal.postMessage({ type: 'present', demande: message.id, onglet: monId, activite: derniereActivite });
        } else if (message.type === 'prendre' && message.onglet === monId && typeof message.url === 'string') {
            const adresse = new URL(message.url, window.location.origin);

            if (adresse.origin !== window.location.origin) return;

            window.focus();
            window.Livewire?.navigate ? window.Livewire.navigate(adresse.href) : (window.location.href = adresse.href);
        }
    };

    // Côté nouvel onglet : cherche un onglet GEC connecté, lui passe le courrier et se ferme.
    const adresse = new URL(window.location.href);

    if (adresse.searchParams.get('depuis') === 'lien') {
        adresse.searchParams.delete('depuis');
        window.history.replaceState(window.history.state, '', adresse.href);

        // Seulement un onglet tout neuf (une seule entrée d'historique), jamais un onglet déjà utilisé :
        // la notification push navigue un onglet existant avec la même adresse, qui ne doit pas se fermer.
        if (window.history.length <= 1 && !window.opener) {
            const idDemande = monId;
            const reponses = [];
            const ecouteur = (e) => {
                if (e.data?.type === 'present' && e.data.demande === idDemande) reponses.push(e.data);
            };

            canal.addEventListener('message', ecouteur);
            canal.postMessage({ type: 'demande', id: idDemande });

            setTimeout(() => {
                canal.removeEventListener('message', ecouteur);

                const choisi = reponses.sort((a, b) => b.activite - a.activite)[0];

                if (!choisi) return;

                canal.postMessage({ type: 'prendre', onglet: choisi.onglet, url: adresse.href });
                // Ne marche que si le navigateur l'autorise ; sinon cet onglet reste ouvert sur le courrier.
                setTimeout(() => window.close(), 150);
            }, 350);
        }
    }
}
