<?php

namespace App\Livewire\Backend;

use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

// Affiche la liste paginée des notifications de l'utilisateur connecté.
#[Title('Notifications')]
class NotificationsIndex extends Component
{
    use WithPagination;

    // Redirige l'utilisateur sans le privilège au lieu de lui montrer une erreur 403.
    public function mount(): void
    {
        if (! Auth::user()->hasPrivilege('general.notifications')) {
            $this->redirectRoute('dashboard', navigate: true);
        }
    }

    public function marquerCommeLue(string $notificationId): void
    {
        Auth::user()->notifications()->whereKey($notificationId)->whereNull('read_at')->first()?->markAsRead();

        // Prévient le badge de la barre latérale pour qu'il se mette à jour.
        $this->dispatch('notifications-mises-a-jour');
    }

    public function marquerToutesCommeLues(): void
    {
        Auth::user()->unreadNotifications->markAsRead();

        $this->dispatch('notifications-mises-a-jour');
    }

    // Ajoute une notification reçue en direct à la liste sans recharger la page.
    #[On('notifications-mises-a-jour')]
    public function rafraichir(): void {}

    public function render(): View
    {
        return view('livewire.frontend.notifications-index', [
            'notifications' => $this->paginer(),
        ]);
    }

    private function paginer(): LengthAwarePaginator
    {
        return Auth::user()->notifications()->latest()->paginate(20);
    }
}
