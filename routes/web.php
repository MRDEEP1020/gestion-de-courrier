<?php

use App\Http\Controllers\ApercuManifesteController;
use App\Http\Controllers\ApercuModeleDechargeController;
use App\Http\Controllers\ApercuPageController;
use App\Http\Controllers\CourrierAccuseReceptionController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\TransfertDechargeController;
use App\Http\Controllers\UtilisateurPhotoController;
use App\Livewire\Backend\CourrierCalendar;
use App\Livewire\Backend\CourrierList;
use App\Livewire\Backend\CourriersEnregistres;
use App\Livewire\Backend\Dashboard;
use App\Livewire\Backend\DossierClassementList;
use App\Livewire\Backend\DossierSurveille;
use App\Livewire\Backend\EditForm;
use App\Livewire\Backend\MesCourriers;
use App\Livewire\Backend\Statistiques;
use App\Livewire\Backend\NotificationsIndex;
use App\Livewire\Backend\OrganisationIndex;
use App\Livewire\Backend\ParametreSysteme;
use App\Livewire\Backend\ProfilList;
use App\Livewire\Backend\RegistrationForm;
use App\Livewire\Backend\RegleList;
use App\Livewire\Backend\ScanForm;
use App\Livewire\Backend\ScanPremier;
use App\Livewire\Backend\SecuriteAudit;
use App\Livewire\Backend\ShowCourrier;
use App\Livewire\Backend\UserList;
use App\Services\ApercuSecurise;
use Illuminate\Support\Facades\Route;

// Pas de page d'accueil publique : la connexion (aux couleurs NSIA) ou le tableau de bord.
Route::get('/', fn () => redirect()->route(\Illuminate\Support\Facades\Auth::check() ? 'dashboard' : 'login'))->name('home');

// Lien des notifications de courrier (e-mail, push) : sans être connecté, ouvre un ACCÈS LIMITÉ à ce seul courrier
// (lecture + accepter / refuser, remise et signature de l'original, transmission, affectation) ; signé, limité dans le temps.
// POST : confirmation du changement de compte sur un navigateur où une autre personne est connectée.
Route::match(['get', 'post'], 'acces/{user}/{courrier}', \App\Http\Controllers\LienConnexionController::class)
    ->whereNumber('courrier')
    ->middleware('throttle:30,1')
    ->name('lien.connexion');

// Quitte l'accès limité pour la connexion normale, qui ramène ensuite au courrier.
Route::post('acces/quitter', function (\Illuminate\Http\Request $request) {
    $courrier = \App\Services\AccesRestreint::courrierId();

    \Illuminate\Support\Facades\Auth::guard('web')->logout();
    $request->session()->invalidate();
    $request->session()->regenerateToken();

    if ($courrier) {
        $request->session()->put('url.intended', route('courriers.show', $courrier));
    }

    return redirect()->route('login');
})->middleware('auth')->name('acces.quitter');

// Permet de changer de langue sans être connecté.
Route::get('langue/{locale}', LocaleController::class)->name('langue.changer');

Route::middleware(['auth', 'verified'])->group(function () {
    // Affiche le tableau de bord.
    Route::livewire('dashboard', Dashboard::class)->name('dashboard');
    Route::post('apparence', \App\Http\Controllers\ApparenceController::class)->name('apparence.enregistrer');

    // Copie sur l'ordinateur de la personne : seulement les fichiers qu'elle a elle-même ajoutés.
    Route::get('copie-poste', [\App\Http\Controllers\CopiePosteController::class, 'manifeste'])->name('copie-poste.manifeste');
    Route::get('copie-poste/{type}/{id}', [\App\Http\Controllers\CopiePosteController::class, 'fichier'])
        ->whereIn('type', ['courrier', 'piece'])->whereNumber('id')->name('copie-poste.fichier');

    // Affiche la page complète des notifications, derrière la cloche de l'en-tête.
    Route::livewire('notifications', NotificationsIndex::class)->name('notifications.index');

    Route::livewire('courriers/nouveau', RegistrationForm::class)->name('courriers.nouveau');
    // Sert les pages filigranées de l'aperçu sécurisé, aucune route ne servant plus le fichier original.
    // Ces trois routes ne s'ouvrent jamais seules dans un onglet : elles servent des images ou des données à la page qui les charge.
    Route::get('apercus/{type}/{id}', ApercuManifesteController::class)
        ->whereIn('type', ApercuSecurise::TYPES)->whereNumber('id')->name('apercus.manifeste')
        ->middleware(\App\Http\Middleware\RefuserNavigationDirecte::class);
    Route::get('apercus/{type}/{id}/{page}', ApercuPageController::class)
        ->whereIn('type', ApercuSecurise::TYPES)->whereNumber(['id', 'page'])->name('apercus.page')
        ->middleware(\App\Http\Middleware\RefuserNavigationDirecte::class);
    // Sert la photo de profil depuis l'application, le stockage étant privé.
    Route::get('utilisateurs/{user}/photo', UtilisateurPhotoController::class)->name('utilisateurs.photo')
        ->middleware(\App\Http\Middleware\RefuserNavigationDirecte::class);
    // Sert le courrier confidentiel avec le même composant que le nouveau courrier, en revérifiant le droit à l'ouverture.
    Route::livewire('courriers/confidentiel', RegistrationForm::class)->name('courriers.confidentiel');
    // Importe d'abord le scan, puis crée le courrier.
    Route::livewire('courriers/numeriser', ScanPremier::class)->name('courriers.numeriser-nouveau');
    // Reçoit le texte lu par le navigateur de l'agent sur un scan du dossier surveillé (voir OCR_NAVIGATEUR).
    Route::post('courriers/brouillons/{brouillon}/ocr', \App\Http\Controllers\BrouillonOcrNavigateurController::class)->name('brouillons.ocr');
    // Redirige l'ancienne file d'attente vers la liste des courriers encore en circuit.
    Route::redirect('courriers/a-traiter', '/courriers/rechercher?statut=actifs')->name('courriers.a-traiter');
    // Place la recherche avant la route générique d'un courrier, pour qu'elle ne soit pas prise pour un identifiant.
    Route::livewire('courriers/rechercher', CourrierList::class)->name('courriers.rechercher');
    // Place le calendrier des échéances avant la route générique d'un courrier.
    Route::livewire('courriers/calendrier', CourrierCalendar::class)->name('courriers.calendrier');
    // Affiche les courriers entrants de la réceptionniste, avant la route générique.
    Route::livewire('courriers/mes-courriers', MesCourriers::class)->name('courriers.mes-courriers');
    // Affiche les statistiques.
    Route::livewire('statistiques', Statistiques::class)->name('statistiques.index');
    Route::livewire('rapports/{famille?}',\App\Livewire\Backend\Rapports::class)->name('rapports.index');
    // PDF d'un rapport sur sa propre adresse, régénéré à chaque chargement (F5 = données à jour) : page « visionneuse » + fichier.
    Route::get('rapports/{famille}/pdf', [\App\Http\Controllers\RapportPdfController::class, 'visionneuse'])->name('rapports.pdf');
    Route::get('rapports/{famille}/pdf/fichier', [\App\Http\Controllers\RapportPdfController::class, 'fichier'])->name('rapports.pdf.fichier');
    // Affiche les courriers enregistrés visibles par l'utilisateur, avant la route générique.
    Route::livewire('courriers/enregistres', CourriersEnregistres::class)->name('courriers.enregistres');
    // Affiche les décharges de remise des originaux papier.
    Route::livewire('decharges', \App\Livewire\Backend\Decharges::class)->name('decharges.index');
    Route::livewire('courriers/{courrierId}/modifier', EditForm::class)->name('courriers.modifier');
    Route::livewire('courriers/{courrierId}/numeriser', ScanForm::class)->name('courriers.numeriser');
    Route::get('courriers/{courrier}/accuse-reception', CourrierAccuseReceptionController::class)->name('courriers.accuse-reception');
    // Imprime la décharge de la remise de l'original au service.
    Route::get('transferts/{transfert}/decharge', TransfertDechargeController::class)->name('transferts.decharge');
    Route::get('transferts/{transfert}/decharge/voir', [TransfertDechargeController::class, 'page'])->name('transferts.decharge.page');
    Route::livewire('courriers/{courrierId}', ShowCourrier::class)->name('courriers.show');

    // Affiche les dossiers et archives, après vérification du droit d'accès.
    Route::livewire('dossiers-classement', DossierClassementList::class)->name('dossiers-classement.index');
    // Vue des armoires du bureau, avec les mêmes droits que les dossiers.
    Route::livewire('armoires', \App\Livewire\Backend\Armoires::class)->name('armoires.index');

    // Gère les règles de classement, réservées à l'administrateur.
    Route::livewire('admin/regles-classement', RegleList::class)->name('admin.regles');
    // Gère l'organigramme, les rattachements, le transfert et le périmètre de permission.
    Route::livewire('admin/organisation', OrganisationIndex::class)->name('admin.organisation');
    // Gère les privilèges par profil.
    Route::livewire('admin/profils', ProfilList::class)->name('admin.profils');
    // Gère les utilisateurs, avec le catalogue de privilèges désormais fixe.
    Route::livewire('admin/utilisateurs', UserList::class)->name('admin.utilisateurs');
    // Règle les paramètres système, comme le numéro de référence et les délais.
    Route::livewire('admin/parametres', ParametreSysteme::class)->name('admin.parametres');
    // Montre en PDF le modèle de décharge saisi avant enregistrement.
    Route::post('admin/parametres/decharge/apercu', ApercuModeleDechargeController::class)->name('admin.parametres.decharge.apercu');
    // Configure le dossier surveillé.
    Route::livewire('admin/dossier-surveille', DossierSurveille::class)->name('admin.dossier-surveille');
    // Essai de l'OCR dans le navigateur, réservé à l'administration (aucune donnée envoyée au serveur).
    Route::get('admin/ocr-navigateur', function () {
        abort_unless(auth()->user()->hasPrivilege('administration.audit'), 403);

        return view('admin.ocr-navigateur');
    })->name('admin.ocr-navigateur');
    // Affiche la sécurité et l'audit : consultations, intégrité et conservation.
    Route::livewire('admin/securite-audit', SecuriteAudit::class)->name('admin.securite-audit');
    // Abonnement de l'appareil courant aux notifications push (PWA).
    Route::post('push/abonnement', [\App\Http\Controllers\AbonnementPushController::class, 'store'])->name('push.abonner');
    Route::delete('push/abonnement', [\App\Http\Controllers\AbonnementPushController::class, 'destroy'])->name('push.desabonner');
    Route::post('push/verifier', [\App\Http\Controllers\AbonnementPushController::class, 'verifier'])->name('push.verifier');
    // Liste les exceptions et erreurs HTTP de la plateforme.
    Route::livewire('admin/erreurs', \App\Livewire\Backend\MoniteurErreurs::class)->name('admin.erreurs');
    // Retire la page de délégation DGA avec l'ancien routage.
});

require __DIR__.'/settings.php';
