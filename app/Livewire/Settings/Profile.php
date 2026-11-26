<?php

namespace App\Livewire\Settings;

use App\Models\OrganizationUnit;
use App\Services\AvatarService;
use App\Services\SauvegardeLocale;
use Flux\Flux;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

// Affiche la fiche du compte en lecture seule, l'utilisateur ne pouvant changer que sa photo.
#[Title('Profile settings')]
class Profile extends Component
{
    use WithFileUploads;

    // Utilise l'envoi de fichier natif de Livewire.
    public $photo = null;

    // Fenêtre du mot de passe de sauvegarde.
    public string $motDePasseActuel = '';

    public string $motDePasseSauvegarde = '';

    public string $motDePasseSauvegarde_confirmation = '';

    // Enregistre la photo dès qu'elle est choisie.
    public function updatedPhoto(AvatarService $avatars): void
    {
        $this->validate(
            ['photo' => ['required', 'image', 'mimes:jpg,jpeg,png', 'extensions:jpg,jpeg,png', 'max:2048']],
            [],
            ['photo' => __('photo')],
        );

        $avatars->televerser(Auth::user(), $this->photo);
        $this->reset('photo');

        Flux::toast(variant: 'success', text: __('Photo mise à jour.'));
    }

    public function retirerPhoto(AvatarService $avatars): void
    {
        $avatars->supprimer(Auth::user());
        $this->reset('photo');

        Flux::toast(variant: 'success', text: __('Photo retirée.'));
    }

    // Ouvre la copie de secours de l'utilisateur sur son PC, protégée par un mot de passe distinct de celui de connexion.
    public function definirMotDePasseSauvegarde(): void
    {
        $this->validate([
            'motDePasseActuel' => ['required', 'string', 'current_password'],
            // Refuse les caractères de contrôle, qui ajouteraient des options à la commande de chiffrement.
            'motDePasseSauvegarde' => ['required', 'string', 'min:8', 'max:128', 'confirmed', 'not_regex:/[\x00-\x1F\x7F]/'],
        ], [
            'motDePasseSauvegarde.not_regex' => __('Le mot de passe de sauvegarde ne peut pas contenir de retour à la ligne ni de caractère de contrôle.'),
        ], [
            'motDePasseActuel' => __('mot de passe de connexion'),
            'motDePasseSauvegarde' => __('mot de passe de sauvegarde'),
        ]);

        if (Hash::check($this->motDePasseSauvegarde, Auth::user()->password)) {
            throw ValidationException::withMessages([
                'motDePasseSauvegarde' => __('Choisissez un mot de passe différent de votre mot de passe de connexion.'),
            ]);
        }

        Auth::user()->forceFill([
            'mot_de_passe_sauvegarde' => $this->motDePasseSauvegarde,
            'mot_de_passe_sauvegarde_le' => now(),
        ])->save();

        $this->reset('motDePasseActuel', 'motDePasseSauvegarde', 'motDePasseSauvegarde_confirmation');
        Flux::modal('mot-de-passe-sauvegarde')->close();
        Flux::toast(variant: 'success', text: __('Mot de passe de sauvegarde enregistré : votre copie sera prête dans quelques instants.'));
    }

    public function retirerMotDePasseSauvegarde(): void
    {
        Auth::user()->forceFill(['mot_de_passe_sauvegarde' => null, 'mot_de_passe_sauvegarde_le' => null])->save();

        Flux::toast(variant: 'success', text: __('Mot de passe de sauvegarde retiré : votre copie personnelle sera supprimée du PC.'));
    }

    #[Computed]
    public function copiePersonnelle(): array
    {
        $user = Auth::user();
        $sauvegarde = app(SauvegardeLocale::class);

        return [
            'active' => $sauvegarde->active(),
            'definie' => $user->mot_de_passe_sauvegarde_le !== null,
            'le' => $user->mot_de_passe_sauvegarde_le,
            'chemin' => $sauvegarde->racine().'/'.SauvegardeLocale::DOSSIER_PERSONNES.'/'.SauvegardeLocale::nomPropre($user->name)." (n°{$user->id})",
        ];
    }

    /** Envoie un e-mail de vérification à l'utilisateur connecté. */
    public function resendVerificationNotification(): void
    {
        $user = Auth::user();

        if ($user->hasVerifiedEmail()) {
            $this->redirectIntended(default: route('dashboard', absolute: false));

            return;
        }

        $user->sendEmailVerificationNotification();

        Flux::toast(variant: 'success', text: __('A new verification link has been sent to your email address.'));
    }

    #[Computed]
    public function hasUnverifiedEmail(): bool
    {
        $user = Auth::user();

        return $user instanceof MustVerifyEmail && ! $user->hasVerifiedEmail();
    }

    // Sépare le nom et le prénom comme sur la page des utilisateurs.
    #[Computed]
    public function nomPrenom(): array
    {
        $morceaux = explode(' ', Auth::user()->name, 2);

        return ['nom' => $morceaux[0] ?? '', 'prenom' => $morceaux[1] ?? ''];
    }

    // Donne le chemin complet de son entité dans l'organigramme.
    #[Computed]
    public function cheminEntite(): ?string
    {
        $entite = Auth::user()->entitePrincipale();

        return $entite?->cheminComplet(OrganizationUnit::query()->get(['id', 'parent_id', 'name']));
    }

    // Liste les personnes à qui il peut transférer un courrier.
    #[Computed]
    public function destinatairesTransfert()
    {
        return Auth::user()->destinatairesTransfert()->orderBy('name')->pluck('users.name');
    }
}
