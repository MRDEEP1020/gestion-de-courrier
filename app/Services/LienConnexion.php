<?php

namespace App\Services;

use App\Models\Courrier;
use App\Models\User;
use Illuminate\Support\Facades\URL;

// Lien des notifications de COURRIER (e-mail, push). Sans être connecté, il ouvre un accès limité à ce seul courrier
// (App\Services\AccesRestreint, demande du 2026-11-25) : jamais le compte complet. Déjà connecté : la fiche, normalement.
// Signé avec la clé de l'application (impossible à modifier ou à fabriquer), propre à son destinataire,
// valable DUREE_HEURES. Les autres notifications (compte, dossier, organisation) gardent un lien simple :
// la connexion habituelle est demandée, puis la page s'ouvre.
class LienConnexion
{
    public const DUREE_HEURES = 72;

    public static function pourCourrier(User $user, Courrier|int $courrier, ?string $onglet = null): string
    {
        return URL::temporarySignedRoute('lien.connexion', now()->addHours(self::DUREE_HEURES), array_filter([
            'user' => $user->id,
            'courrier' => $courrier instanceof Courrier ? $courrier->id : $courrier,
            'onglet' => $onglet,
        ]));
    }
}
