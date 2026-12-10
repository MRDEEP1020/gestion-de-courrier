// Traduit un message affiché par le JavaScript, avec le français comme clé et comme texte par défaut.
// Les traductions arrivent dans la page, dans le bloc JSON « gec-traductions » (partials/traductions-js).
export function traduire(texte, valeurs = {}) {
    let traductions = {};

    try {
        traductions = JSON.parse(document.getElementById('gec-traductions')?.textContent || '{}');
    } catch (erreur) {}

    return Object.entries(valeurs).reduce(
        (resultat, [nom, valeur]) => resultat.replace(`:${nom}`, valeur),
        traductions[texte] ?? texte,
    );
}
