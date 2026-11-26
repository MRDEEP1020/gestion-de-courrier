<?php

namespace App\Concerns;

use LogicException;

// Interdit toute modification ou suppression d'une ligne de journal par le modèle.
trait EcritureSeule
{
    public static function bootEcritureSeule(): void
    {
        static::updating(function ($ligne) {
            throw new LogicException(class_basename($ligne).' est en écriture seule : une entrée existante ne se modifie jamais.');
        });

        static::deleting(function ($ligne) {
            throw new LogicException(class_basename($ligne).' est en écriture seule : une entrée existante ne se supprime jamais.');
        });
    }
}
