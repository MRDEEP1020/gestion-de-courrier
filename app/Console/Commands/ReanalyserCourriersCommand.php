<?php

namespace App\Console\Commands;

use App\Jobs\ReanalyserCourriersJob;
use Illuminate\Console\Command;

class ReanalyserCourriersCommand extends Command
{
    protected $signature = 'courriers:reanalyser
                            {--tous : Inclure aussi les courriers dont le classement a déjà été validé ou ignoré}';

    protected $description = 'Module 3 - relance le classement automatique des courriers existants (via la queue indexation)';

    public function handle(): int
    {
        $tous = (bool) $this->option('tous');
        $nombre = ReanalyserCourriersJob::cibles($tous)->count();

        // Délègue tout au job, qui parcourt la table et confie chaque courrier à l'indexation.
        ReanalyserCourriersJob::dispatch($tous)->onQueue('indexation');

        $this->info("Réanalyse planifiée pour {$nombre} courrier(s) - traitée par le worker de queue (queue « indexation »).");

        return self::SUCCESS;
    }
}
