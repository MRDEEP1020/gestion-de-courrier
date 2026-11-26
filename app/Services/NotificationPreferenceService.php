<?php

namespace App\Services;

use App\Models\Parametre;
use App\Models\User;
use InvalidArgumentException;
use App\Notifications\CanalPush;

class NotificationPreferenceService
{
    public const CATEGORIES = [
        'courriers' => [
            'label' => 'Événements de courrier',
            'description' => 'Affectations, transferts, validations et autres étapes du circuit.',
        ],
        'alertes_sla' => [
            'label' => 'Alertes de délai (SLA)',
            'description' => 'Alertes d’échéance, relances et escalades.',
        ],
        'comptes' => [
            'label' => 'Compte utilisateur',
            'description' => 'Modifications, activation et désactivation de votre compte.',
        ],
        'dossiers' => [
            'label' => 'Dossiers partagés',
            'description' => 'Partage ou retrait d’accès aux dossiers de classement.',
        ],
        'organisation' => [
            'label' => 'Organisation',
            'description' => 'Rattachements et désignations comme responsable.',
        ],
    ];

    public const CANAUX = ['email', 'application'];

    // Réserve le choix des canaux au privilège dédié, le rythme des rappels de retard restant réglable par tous.
    public const PRIVILEGE_CANAUX = 'general.choisir_canaux_notification';

    public function preferencesParDefaut(): array
    {
        $preferences = array_fill_keys(
            array_keys(self::CATEGORIES),
            ['email' => true, 'application' => true],
        );

        foreach (Parametre::actuel()->notifications_defaut ?? [] as $categorie => $canaux) {
            if (! isset($preferences[$categorie]) || ! is_array($canaux)) {
                continue;
            }

            foreach (self::CANAUX as $canal) {
                if (array_key_exists($canal, $canaux) && is_bool($canaux[$canal])) {
                    $preferences[$categorie][$canal] = $canaux[$canal];
                }
            }
        }

        return $preferences;
    }

    /** Donne le réglage appliqué à l'utilisateur par catégorie et canal : le sien, ou celui de l'administrateur sans le privilège. */
    public function preferencesDe(User $user): array
    {
        $preferences = $this->preferencesParDefaut();

        if (! $user->hasPrivilege(self::PRIVILEGE_CANAUX)) {
            return $preferences;
        }

        $enregistrees = is_array($user->preferences_notifications) ? $user->preferences_notifications : [];

        foreach ($preferences as $categorie => $canaux) {
            foreach (self::CANAUX as $canal) {
                $personnelle = $enregistrees[$categorie][$canal] ?? null;
                if (is_bool($personnelle)) {
                    $preferences[$categorie][$canal] = $personnelle;
                }
            }
        }

        return $preferences;
    }

    public function canaux(object $notifiable, string $categorie): array
    {
        if (! $notifiable instanceof User) {
            throw new InvalidArgumentException('Les préférences de notification GEC nécessitent un utilisateur.');
        }

        if (! array_key_exists($categorie, self::CATEGORIES)) {
            throw new InvalidArgumentException("Catégorie de notification inconnue : {$categorie}.");
        }

        ['email' => $email, 'application' => $application] = $this->preferencesDe($notifiable)[$categorie];
        $canaux = [];

        if ($email) {
            $canaux[] = 'mail';
        }

        if ($application) {
            $canaux[] = 'database';
            $canaux[] = 'broadcast';

            // Notification système sur les appareils où la personne a autorisé le push.
            if ($notifiable->pushSubscriptions()->exists()) {
                $canaux[] = CanalPush::class;
            }
        }

        return $canaux;
    }

    public function peutNotifier(object $notifiable, string $categorie): bool
    {
        return $this->canaux($notifiable, $categorie) !== [];
    }
}
