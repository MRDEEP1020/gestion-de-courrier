import Echo from 'laravel-echo';

import Pusher from 'pusher-js';
window.Pusher = Pusher;

// Passe par l'adresse de la page quand le chemin est défini, sinon se connecte directement à l'hôte et au port de Reverb.
const chemin = import.meta.env.VITE_REVERB_PATH;
const pageHttps = window.location.protocol === 'https:';

// Abandonne la connexion après un échec puis réessaie de plus en plus rarement, pour ne pas encombrer le lien de partage quand Reverb est arrêté.
function ralentirLesReconnexions(echo) {
    const connexion = echo.connector?.pusher?.connection;

    if (!connexion) {
        return;
    }

    let echecs = 0;
    let minuteur = null;

    connexion.bind('state_change', ({ current }) => {
        if (current === 'connected') {
            echecs = 0;
            clearTimeout(minuteur);
        } else if (current === 'unavailable') {
            echecs++;
            echo.disconnect();
            clearTimeout(minuteur);
            minuteur = setTimeout(() => echo.connect(), Math.min(60000, 10000 * 2 ** (echecs - 1)));
        }
    });
}

// Pusher (service hébergé, aucun processus à lancer) quand BROADCAST_CONNECTION=pusher, sinon Reverb.
const viaPusher = import.meta.env.VITE_BROADCAST_CONNECTION === 'pusher';

window.Echo = new Echo(viaPusher
    ? {
        broadcaster: 'pusher',
        key: import.meta.env.VITE_PUSHER_APP_KEY,
        cluster: import.meta.env.VITE_PUSHER_APP_CLUSTER,
        forceTLS: true,
    }
    : chemin
    ? {
        broadcaster: 'reverb',
        key: import.meta.env.VITE_REVERB_APP_KEY,
        wsHost: window.location.hostname,
        wsPort: window.location.port || 80,
        wssPort: window.location.port || 443,
        wsPath: chemin,
        forceTLS: pageHttps,
        enabledTransports: ['ws', 'wss'],
    }
    : {
        broadcaster: 'reverb',
        key: import.meta.env.VITE_REVERB_APP_KEY,
        wsHost: import.meta.env.VITE_REVERB_HOST,
        wsPort: import.meta.env.VITE_REVERB_PORT ?? 80,
        wssPort: import.meta.env.VITE_REVERB_PORT ?? 443,
        forceTLS: (import.meta.env.VITE_REVERB_SCHEME ?? 'https') === 'https',
        enabledTransports: ['ws', 'wss'],
    });

ralentirLesReconnexions(window.Echo);
