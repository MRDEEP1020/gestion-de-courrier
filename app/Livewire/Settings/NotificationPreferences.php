<?php

namespace App\Livewire\Settings;

use App\Models\Parametre;
use App\Models\User;
use App\Notifications\PushTestNotification;
use App\Services\NotificationPreferenceService;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

// Affiche un interrupteur par catégorie et par canal, enregistré aussitôt, en ne gardant que les écarts avec l'administrateur.
#[Title('Notification preferences')]
class NotificationPreferences extends Component
{
    /** Réglage appliqué : [categorie => ['email' => bool, 'application' => bool]]. */
    public array $preferences = [];

    // Intervalle personnel des rappels de retard en heures, ou celui de l'administrateur quand il est vide.
    #[Locked]
    public ?int $relanceHeures = null;

    public function mount(): void
    {
        $this->charger();
    }

    // Envoie tout de suite une notification push d'essai à tous les appareils activés de la personne.
    public function envoyerPushTest(): void
    {
        $user = Auth::user();

        if (! $user->pushSubscriptions()->exists()) {
            Flux::toast(variant: 'warning', text: __('Autorisez d\'abord les notifications sur cet appareil.'));

            return;
        }

        try {
            $user->notifyNow(new PushTestNotification);
            Flux::toast(variant: 'success', text: __('Notification d\'essai envoyée : elle doit apparaître dans quelques secondes.'));
        } catch (\Throwable $e) {
            report($e);
            Flux::toast(variant: 'danger', text: __('Envoi impossible : :m', ['m' => $e->getMessage()]));
        }
    }

    // Réserve les interrupteurs e-mail et application au privilège dédié, les rappels de retard restant ouverts à tous.
    #[Computed]
    public function peutChoisirCanaux(): bool
    {
        return Auth::user()->hasPrivilege(NotificationPreferenceService::PRIVILEGE_CANAUX);
    }

    public function updatedPreferences(): void
    {
        abort_unless($this->peutChoisirCanaux, 403);

        $this->enregistrer();
    }

    // Minuteur de 1 heure à 10 jours, et rien de personnel n'est gardé s'il égale le réglage de l'administrateur.
    public function definirRelance(int $jours, int $heures): void
    {
        $total = $jours * 24 + $heures;

        if ($jours < 0 || $jours > 10 || $heures < 0 || $heures > 23 || $total < 1 || $total > User::RELANCE_SLA_HEURES_MAX) {
            throw ValidationException::withMessages(['relance' => __('Choisissez un intervalle entre 1 heure et 10 jours.')]);
        }

        $this->relanceHeures = $total === $this->relanceHeuresParDefaut() ? null : $total;

        $this->enregistrer();
        $this->signalerRelance();

        // Le minuteur vit dans une fenêtre.
        Flux::modal('minuteur-relance')->close();
    }

    public function relanceParDefaut(): void
    {
        $this->relanceHeures = null;

        $this->enregistrer();
        $this->signalerRelance();
    }

    public function enregistrer(): void
    {
        $preferences = [];

        // Ne retient que les catégories connues, et aucun canal sans le privilège.
        if ($this->peutChoisirCanaux) {
            $regles = [];

            foreach (NotificationPreferenceService::CATEGORIES as $categorie => $details) {
                foreach (NotificationPreferenceService::CANAUX as $canal) {
                    $regles["preferences.{$categorie}.{$canal}"] = ['required', 'boolean'];
                }
            }

            $this->validate($regles);

            $defauts = $this->defauts();

            foreach (NotificationPreferenceService::CATEGORIES as $categorie => $details) {
                foreach (NotificationPreferenceService::CANAUX as $canal) {
                    $valeur = (bool) $this->preferences[$categorie][$canal];
                    $preferences[$categorie][$canal] = $valeur === $defauts[$categorie][$canal] ? null : $valeur;
                }
            }
        }

        // N'écrit plus l'ancienne clé en jours.
        $preferences['sla_relance_heures'] = $this->relanceHeures;

        $personnalise = collect($preferences)->flatten()->contains(fn ($valeur) => $valeur !== null);

        Auth::user()->forceFill(['preferences_notifications' => $personnalise ? $preferences : null])->save();

        Flux::toast(variant: 'success', text: __('Préférences de notification enregistrées.'));
    }

    public function reinitialiser(): void
    {
        Auth::user()->forceFill(['preferences_notifications' => null])->save();

        $this->charger();
        $this->signalerRelance();

        Flux::toast(variant: 'success', text: __('Réglages de l\'administrateur rétablis.'));
    }

    /** Catégories dont le réglage affiché diffère de celui de l'administrateur. */
    #[Computed]
    public function personnalisees(): array
    {
        if (! $this->peutChoisirCanaux) {
            return [];
        }

        $defauts = $this->defauts();
        $personnalisees = [];

        foreach (NotificationPreferenceService::CATEGORIES as $categorie => $details) {
            foreach (NotificationPreferenceService::CANAUX as $canal) {
                if ((bool) ($this->preferences[$categorie][$canal] ?? false) !== $defauts[$categorie][$canal]) {
                    $personnalisees[] = $categorie;
                    break;
                }
            }
        }

        return $personnalisees;
    }

    public function relanceHeuresParDefaut(): int
    {
        return Parametre::actuel()->sla_relance_jours * 24;
    }

    /** Intervalle réellement appliqué, en heures. */
    public function relanceAppliquee(): int
    {
        return $this->relanceHeures ?? $this->relanceHeuresParDefaut();
    }

    // Formate la durée, par exemple « 2 jours 6 heures ».
    public static function libelleIntervalle(int $heures): string
    {
        $jours = intdiv($heures, 24);
        $reste = $heures % 24;

        return collect([
            $jours > 0 ? trans_choice(':count jour|:count jours', $jours, ['count' => $jours]) : null,
            $reste > 0 ? trans_choice(':count heure|:count heures', $reste, ['count' => $reste]) : null,
        ])->filter()->implode(' ');
    }

    private function defauts(): array
    {
        return app(NotificationPreferenceService::class)->preferencesParDefaut();
    }

    private function charger(): void
    {
        $user = Auth::user();

        $this->preferences = app(NotificationPreferenceService::class)->preferencesDe($user);
        $this->relanceHeures = $user->relanceSlaPersonnelleHeures();
    }

    // Envoie l'intervalle appliqué aux roues, qui ne se rafraîchissent pas toutes seules.
    private function signalerRelance(): void
    {
        $heures = $this->relanceAppliquee();

        $this->dispatch('relance-replacee', jours: intdiv($heures, 24), heures: $heures % 24);
    }
}
