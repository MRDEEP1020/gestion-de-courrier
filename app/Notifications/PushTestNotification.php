<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;
use NotificationChannels\WebPush\WebPushChannel;
use NotificationChannels\WebPush\WebPushMessage;

// Notification push d'essai, envoyée depuis Paramètres › Notifications pour vérifier l'appareil.
class PushTestNotification extends Notification
{
    public function via(object $notifiable): array
    {
        return [WebPushChannel::class];
    }

    public function toWebPush(object $notifiable, $notification): WebPushMessage
    {
        // Même présentation que les vraies alertes : titre court, lignes d'information, boutons.
        return (new WebPushMessage)
            ->title(__('Notifications push activées'))
            ->body(__('Les alertes GEC s\'afficheront ici, même onglet fermé.')."\n".__('Exemple : « Courrier à accepter » · référence · objet · auteur'))
            ->icon(CanalPush::icone())
            ->badge('/icons/badge-96.png')
            ->lang('fr')
            ->tag('gec-test')
            ->renotify()
            ->action(__('Ouvrir'), 'ouvrir')
            ->action(__('Toutes les notifications'), 'toutes')
            ->data([
                'url' => route('notifications.index'),
                'toutes' => route('notifications.index'),
                'horodatage' => now()->getTimestampMs(),
            ]);
    }
}
