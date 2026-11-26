<?php

namespace App\Jobs;

use App\Services\SauvegardeLocale;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;

// Synchronise la copie de secours sur le PC chaque heure et après chaque changement, une seule fois à la fois.
class SauvegarderDocumentsLocalementJob implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 10;

    public $timeout = 3600;

    public function middleware(): array
    {
        return [(new WithoutOverlapping('sauvegarde-locale'))->releaseAfter(30)->expireAfter(3600)];
    }

    public function handle(SauvegardeLocale $sauvegarde): void
    {
        if (! $sauvegarde->active()) {
            return;
        }

        $stats = $sauvegarde->synchroniser();

        // Affiche l'état dans la page Sécurité et audit.
        Cache::forever(SauvegardeLocale::CLE_ETAT, [...$stats, 'le' => now()->toIso8601String()]);
    }
}
