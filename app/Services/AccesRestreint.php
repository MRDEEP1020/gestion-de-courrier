<?php

namespace App\Services;

use App\Models\Courrier;
use App\Models\PieceJointe;
use App\Models\TransfertService;
use Illuminate\Http\Request;

// Accès limité à UN courrier, ouvert par le lien d'un e-mail ou d'une notification push quand la personne
// n'est pas connectée (demande du 2026-11-25) : seule la fiche de ce courrier s'affiche, sans le reste de GEC,
// et seules les actions du circuit jusqu'à l'affectation sont permises. Pour tout le reste : « Se connecter à GEC ».
// Garde-fous : le middleware LimiterAccesRestreint (pages) et les crochets Livewire de l'AppServiceProvider (actions).
class AccesRestreint
{
    public const CLE = 'acces_restreint';

    // Actions de la fiche permises : accepter ou refuser le transfert, remise et signature de l'original (décharge),
    // transmission à une unité et affectation.
    public const ACTIONS = [
        'accepterTransfert', 'refuserTransfert', 'marquerOriginalRemis', 'signerReceptionOriginal', 'transmettre', 'affecter',
    ];

    // Appels internes de Livewire sans effet propre (rafraîchissement, événements temps réel de la fiche).
    public const APPELS_INTERNES = ['$refresh', '__dispatch'];

    public static function actif(): bool
    {
        return app()->bound('session') && session()->has(self::CLE);
    }

    public static function courrierId(): ?int
    {
        $id = app()->bound('session') ? session(self::CLE.'.courrier_id') : null;

        return $id === null ? null : (int) $id;
    }

    public static function ouvrir(int $courrierId): void
    {
        session([self::CLE => ['courrier_id' => $courrierId]]);
    }

    public static function fermer(): void
    {
        if (app()->bound('session')) {
            session()->forget(self::CLE);
        }
    }

    public static function methodeAutorisee(string $methode): bool
    {
        return in_array($methode, self::ACTIONS, true) || in_array($methode, self::APPELS_INTERNES, true);
    }

    // Pages et fichiers liés au courrier autorisé : sa fiche, son bordereau, la décharge de ses transferts,
    // l'aperçu de son document et de ses pièces jointes.
    public static function routeAutorisee(Request $request): bool
    {
        $id = self::courrierId();
        $idDe = fn ($valeur) => $valeur instanceof \Illuminate\Database\Eloquent\Model ? $valeur->getKey() : (int) $valeur;

        return match (true) {
            $request->routeIs('courriers.show') => (int) $request->route('courrierId') === $id,
            $request->routeIs('courriers.bordereau') => $idDe($request->route('courrier')) === $id,
            $request->routeIs('transferts.decharge', 'transferts.decharge.page') => (int) TransfertService::whereKey($idDe($request->route('transfert')))->value('courrier_id') === $id,
            $request->routeIs('apercus.*') => match ($request->route('type')) {
                ApercuSecurise::TYPE_COURRIER => (int) $request->route('id') === $id,
                ApercuSecurise::TYPE_PIECE_JOINTE => (int) PieceJointe::whereKey((int) $request->route('id'))->value('courrier_id') === $id,
                default => false,
            },
            default => false,
        };
    }

    public static function adresseDuCourrier(): string
    {
        return route('courriers.show', self::courrierId());
    }

    public static function courrier(): ?Courrier
    {
        return self::courrierId() ? Courrier::find(self::courrierId()) : null;
    }
}
