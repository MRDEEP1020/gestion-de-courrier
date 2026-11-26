<?php

namespace App\Jobs;

use App\Models\Courrier;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

class ReanalyserCourriersJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    // Relance le classement automatique sur les courriers existants, par paquets, en déléguant chacun à l'indexation.
    public function __construct(public bool $tous = false) {}

    /** Liste les courriers concernés : ceux sans décision de l'agent, ou tous avec l'option. */
    public static function cibles(bool $tous = false): Builder
    {
        return Courrier::query()
            ->when(! $tous, fn (Builder $query) => $query->whereIn('classement_statut', ['non_classe', 'propose']));
    }

    public function handle(): void
    {
        $total = 0;

        self::cibles($this->tous)->select('id')->chunkById(200, function ($courriers) use (&$total) {
            foreach ($courriers as $courrier) {
                IndexCourrierJob::dispatch($courrier)->onQueue('indexation');
                $total++;
            }
        });

        Log::info('Réanalyse du classement automatique planifiée', ['courriers' => $total, 'tous' => $this->tous]);
    }

    // Journalise l'échec de façon exploitable.
    public function failed(?Throwable $exception): void
    {
        Log::error('Échec de la réanalyse du classement automatique', [
            'tous' => $this->tous,
            'erreur' => $exception?->getMessage(),
        ]);
    }

    public function backoff(): array
    {
        return [10, 30, 60];
    }
}
