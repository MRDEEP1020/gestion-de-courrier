<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

// Rend visibles deux pannes silencieuses : le planificateur arrêté et la copie de secours sur le même serveur.
class EtatSysteme
{
    public const CLE_BATTEMENT = 'gec.planificateur.dernier_passage';

    // Considère le planificateur arrêté au-delà de ce délai.
    public const MINUTES_TOLEREES = 10;

    public static function dernierBattement(): ?Carbon
    {
        $le = Cache::get(self::CLE_BATTEMENT);

        return $le ? Carbon::parse($le) : null;
    }

    public static function planificateurActif(): bool
    {
        $dernier = self::dernierBattement();

        return $dernier !== null && $dernier->gt(now()->subMinutes(self::MINUTES_TOLEREES));
    }

    // Indique si la copie de secours est absente, sur le même serveur ou séparée.
    public static function etatSauvegarde(): string
    {
        $principal = config('filesystems.disks.s3');
        $secours = config('filesystems.disks.s3_backup');

        if (blank($secours['bucket'] ?? null)) {
            return 'absente';
        }

        $hote = fn (?string $adresse) => strtolower((string) parse_url((string) $adresse, PHP_URL_HOST)).':'.(parse_url((string) $adresse, PHP_URL_PORT) ?? '');

        // Sans adresse explicite, les deux disques ne sont séparés que dans des régions différentes.
        $meme = filled($principal['endpoint'] ?? null) || filled($secours['endpoint'] ?? null)
            ? $hote($principal['endpoint'] ?? null) === $hote($secours['endpoint'] ?? null)
            : ($principal['region'] ?? null) === ($secours['region'] ?? null);

        return $meme ? 'meme_serveur' : 'separee';
    }
}
