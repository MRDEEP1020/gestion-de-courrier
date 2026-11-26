<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;
use NotificationChannels\WebPush\WebPushChannel;
use Throwable;

// Canal push qui ne fait jamais échouer la notification : s'il plante (service push injoignable, OpenSSL mal configuré…),
// l'erreur est signalée au moniteur et la cloche et l'e-mail, déjà partis, ne sont pas renvoyés en double.
// Enveloppe le canal du paquet au lieu d'en hériter : le paquet ne fournit ses dépendances qu'à sa propre classe.
class CanalPush
{
    public function __construct(private WebPushChannel $canal) {}

    // Icône des notifications push, versionnée par sa date de modification : le navigateur ne la garde pas en cache après un changement de logo.
    public static function icone(): string
    {
        return '/apple-touch-icon.png?v='.(@filemtime(public_path('apple-touch-icon.png')) ?: 1);
    }

    public function send(mixed $notifiable, Notification $notification): void
    {
        try {
            $this->canal->send($notifiable, $notification);
        } catch (Throwable $e) {
            report($e);
        }
    }
}
