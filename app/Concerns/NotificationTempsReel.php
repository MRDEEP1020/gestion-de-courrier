<?php

namespace App\Concerns;

use Illuminate\Notifications\Messages\BroadcastMessage;
use Illuminate\Support\Str;
use NotificationChannels\WebPush\WebPushMessage;

// Diffuse aussi chaque notification en direct sur le canal privé de son destinataire, pour que la cloche se mette à jour sans rechargement.
trait NotificationTempsReel
{
    // Donne un nom d'événement fixe, écouté par la cloche.
    public function broadcastAs(): string
    {
        return 'notification.gec';
    }

    // Diffuse le même contenu que la notification en base, sur la file prioritaire elle aussi.
    public function toBroadcast(object $notifiable): BroadcastMessage
    {
        return (new BroadcastMessage($this->toDatabase($notifiable)))->onQueue('notifications');
    }

    // File « notifications », traitée AVANT l'OCR et les tâches lourdes (voir taches-windows.ps1) :
    // un e-mail, la cloche ou une alerte push ne patiente plus derrière un scan ou une conversion PDF/A.
    public function viaQueues(): array
    {
        return array_fill_keys(['mail', 'database', 'broadcast', \App\Notifications\CanalPush::class], 'notifications');
    }

    // Notification système (PWA), même onglet fermé : titre court de l'événement, puis une ligne par information
    // (référence et objet, auteur, commentaire), boutons « Ouvrir » et « Toutes les notifications ».
    // Une notification peut fournir son propre contenu via contenuPush() ; sinon, celui de la cloche est repris.
    // Le sous-libellé est déjà vide pour un courrier confidentiel : son objet n'apparaît donc jamais à l'écran.
    public function toWebPush(object $notifiable, $notification): WebPushMessage
    {
        $donnees = $this->toDatabase($notifiable);
        $contenu = method_exists($this, 'contenuPush') ? $this->contenuPush() : [];

        $lignes = $contenu['lignes'] ?? [
            $donnees['sous_libelle'] ?? null,
            filled($donnees['envoye_par'] ?? null) ? __('Par :nom', ['nom' => $donnees['envoye_par']]) : null,
        ];
        $urgent = (bool) ($contenu['urgent'] ?? false);

        $message = (new WebPushMessage)
            ->title(Str::limit($contenu['titre'] ?? ($donnees['libelle'] ?? 'GEC'), 80))
            ->body(Str::limit(implode("\n", array_filter($lignes, 'filled')), 220))
            ->icon(\App\Notifications\CanalPush::icone())
            ->badge('/icons/badge-96.png')
            ->lang('fr')
            ->tag('gec-'.$this->id)
            ->renotify()
            // Une alerte urgente (retard, relance) reste à l'écran jusqu'à ce qu'on la traite.
            ->requireInteraction($urgent)
            ->action(__('Ouvrir'), 'ouvrir')
            ->action(__('Toutes les notifications'), 'toutes')
            ->data([
                // Même lien que le bouton de l'e-mail (lienExterne), sinon celui de la cloche.
                'url' => method_exists($this, 'lienExterne') ? $this->lienExterne($notifiable) : ($donnees['lien'] ?? route('notifications.index')),
                'toutes' => route('notifications.index'),
                'horodatage' => now()->getTimestampMs(),
            ]);

        return $urgent ? $message->options(['urgency' => 'high']) : $message;
    }

    // Lien d'e-mail ou de push vers un courrier : sans être connecté, un accès limité à ce seul courrier
    // (jamais le compte complet) ; adresse simple pour un destinataire sans compte.
    protected function lienCourrier(object $notifiable, \App\Models\Courrier $courrier, ?string $onglet = null): string
    {
        return $notifiable instanceof \App\Models\User
            ? \App\Services\LienConnexion::pourCourrier($notifiable, $courrier, $onglet)
            : route('courriers.show', array_filter(['courrierId' => $courrier->id, 'onglet' => $onglet]));
    }
}
