// Formulaires classiques (envoi de page, sans Livewire) qui ont un bouton <x-bouton-envoi> :
// dès l'envoi, le formulaire reçoit data-envoi, ce qui passe le bouton en chargement (roue + texte, voir app.css) ;
// un second envoi est ignoré ; un retour arrière du navigateur remet le bouton à zéro.
// Les boutons Livewire n'en ont pas besoin : Flux et l'attribut data-loading de Livewire s'en chargent.

document.addEventListener('submit', (e) => {
    const formulaire = e.target;

    if (!(formulaire instanceof HTMLFormElement) || !formulaire.querySelector('[data-bouton-envoi]')) {
        return;
    }

    if (formulaire.dataset.envoi === '1') {
        e.preventDefault();

        return;
    }

    if (!e.defaultPrevented) {
        formulaire.dataset.envoi = '1';
    }
});

window.addEventListener('pageshow', () => {
    document.querySelectorAll('form[data-envoi]').forEach((formulaire) => delete formulaire.dataset.envoi);
});
