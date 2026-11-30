<?php

namespace App\Livewire\Backend;

use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;

// Affiche la cloche de notifications de l'utilisateur connecté, qui se met à jour à chaque changement de page.
class NotificationBell extends Component
{
    // Identifiant du destinataire, utilisé pour écouter son canal privé.
    public int $utilisateurId = 0;

    public function mount(): void
    {
        $this->utilisateurId = (int) Auth::id();
    }

    // Rafraîchit la liste et le compteur quand une notification arrive en direct, sans pop-up (retiré le 2026-11-30 à la demande de l'utilisateur).
    #[On('echo-private:App.Models.User.{utilisateurId},.notification.gec')]
    public function notificationRecue(array $notification = []): void
    {
        unset($this->notifications, $this->nombreNonLues);

        $this->dispatch('notifications-mises-a-jour');
    }

    #[Computed]
    public function notifications()
    {
        return Auth::user()->notifications()->latest()->take(8)->get();
    }

    #[Computed]
    public function nombreNonLues(): int
    {
        return Auth::user()->unreadNotifications()->count();
    }

    public function marquerCommeLue(string $notificationId): void
    {
        Auth::user()->notifications()->whereKey($notificationId)->whereNull('read_at')->first()?->markAsRead();

        unset($this->notifications, $this->nombreNonLues);

        // Prévient la barre latérale pour que son badge de notifications se mette à jour.
        $this->dispatch('notifications-mises-a-jour');
    }

    public function marquerToutesCommeLues(): void
    {
        Auth::user()->unreadNotifications->markAsRead();

        unset($this->notifications, $this->nombreNonLues);

        $this->dispatch('notifications-mises-a-jour');
    }

    // Se rafraîchit quand la page des notifications marque des messages comme lus.
    #[On('notifications-mises-a-jour')]
    public function rafraichir(): void
    {
        unset($this->notifications, $this->nombreNonLues);
    }

    public function render()
    {
        return view('livewire.frontend.notification-bell');
    }
}
