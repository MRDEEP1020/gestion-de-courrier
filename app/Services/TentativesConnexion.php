<?php

namespace App\Services;

use App\Models\TentativeConnexion;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

// Bloque un compte après trois échecs de connexion consécutifs, même avec le bon mot de passe.
class TentativesConnexion
{
    public const MAX_ECHECS = 3;

    public const DUREE_MINUTES = 15;

    // Bloque aussi une adresse qui accumule trop d'échecs sur tous les comptes confondus.
    public const MAX_ECHECS_PAR_IP = 20;

    public function ipBloqueeJusqua(?string $ip): ?Carbon
    {
        if (blank($ip)) {
            return null;
        }

        $echecs = TentativeConnexion::where('ip', $ip)
            ->where('resultat', TentativeConnexion::ECHEC)
            ->where('created_at', '>=', now()->subMinutes(self::DUREE_MINUTES));

        if ((clone $echecs)->count() < self::MAX_ECHECS_PAR_IP) {
            return null;
        }

        return Carbon::parse($echecs->max('created_at'))->addMinutes(self::DUREE_MINUTES);
    }

    public static function cle(string $email): string
    {
        return Str::lower(trim($email));
    }

    // Donne la fin du blocage, ou rien si le compte n'est pas bloqué.
    public function bloqueJusqua(string $email): ?Carbon
    {
        $email = self::cle($email);
        $debut = now()->subMinutes(self::DUREE_MINUTES);

        $reset = TentativeConnexion::where('email', $email)
            ->whereIn('resultat', [TentativeConnexion::REUSSIE, TentativeConnexion::DEBLOQUEE])
            ->where('created_at', '>=', $debut)->max('created_at');

        $echecs = TentativeConnexion::where('email', $email)
            ->where('resultat', TentativeConnexion::ECHEC)
            ->where('created_at', '>=', $reset ? Carbon::parse($reset) : $debut)
            ->when($reset, fn ($q) => $q->where('created_at', '>', $reset));

        if ((clone $echecs)->count() < self::MAX_ECHECS) {
            return null;
        }

        return Carbon::parse($echecs->max('created_at'))->addMinutes(self::DUREE_MINUTES);
    }

    public function enregistrer(string $email, string $resultat, ?Request $requete = null, ?int $userId = null): void
    {
        $requete ??= request();
        $email = self::cle($email);

        TentativeConnexion::create([
            'email' => Str::limit($email, 250, ''),
            'user_id' => $userId ?? User::where('email', $email)->value('id'),
            'resultat' => $resultat,
            'ip' => $requete->ip(),
            'navigateur' => Str::limit((string) $requete->userAgent(), 250, ''),
        ]);
    }

    public function debloquer(string $email): void
    {
        $this->enregistrer($email, TentativeConnexion::DEBLOQUEE);
    }
}
