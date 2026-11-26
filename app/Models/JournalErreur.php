<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

// Une erreur de la plateforme : exception ou réponse HTTP 4xx/5xx.
class JournalErreur extends Model
{
    public const UPDATED_AT = null;

    // Réponses ordinaires qui ne sont pas des erreurs à surveiller.
    private const IGNORES = [401, 419, 422];

    protected $table = 'journal_erreurs';

    protected $fillable = ['code', 'exception', 'message', 'url', 'methode', 'user_id', 'ip', 'fichier', 'trace', 'vu_le'];

    protected function casts(): array
    {
        return ['vu_le' => 'datetime'];
    }

    public function utilisateur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    // Enregistre l'erreur sans jamais en provoquer une autre : la page d'erreur doit rester servie.
    public static function enregistrer(Throwable $e, ?Request $requete = null, ?int $code = null): void
    {
        try {
            $code ??= $e instanceof HttpExceptionInterface ? $e->getStatusCode() : 500;

            if (in_array($code, self::IGNORES, true) || $code < 400) {
                return;
            }

            static::create([
                'code' => $code,
                'exception' => class_basename($e),
                'message' => Str::limit($e->getMessage() ?: class_basename($e), 1000),
                'url' => $requete ? '/'.ltrim($requete->path(), '/') : null,
                'methode' => $requete?->method(),
                'user_id' => Auth::id(),
                'ip' => $requete?->ip(),
                'fichier' => $e->getFile().':'.$e->getLine(),
                'trace' => Str::limit($e->getTraceAsString(), 20000),
            ]);
        } catch (Throwable) {
            // Journaliser ne doit jamais casser la réponse.
        }
    }

    // Premier endroit du code de GEC (hors Laravel/vendor) par où l'erreur est passée : le fichier à corriger.
    public function origine(): ?string
    {
        // Accès refusé au disque (fichier verrouillé par Windows ou l'antivirus) : problème du serveur, pas du code.
        if (preg_match('/Access is denied|Permission denied|No space left/i', (string) $this->message)) {
            return null;
        }

        // Une erreur de vue nomme directement le fichier Blade fautif.
        if (preg_match('/\(View: ([^)]+)\)/', (string) $this->message, $m)) {
            return $this->cheminRelatif($m[1]);
        }

        $candidats = array_filter([$this->fichier]);
        preg_match_all('/^#\d+ (.+?)\((\d+)\)/m', (string) $this->trace, $lignes, PREG_SET_ORDER);
        foreach ($lignes as [, $chemin, $ligne]) {
            $candidats[] = $chemin.':'.$ligne;
        }

        $racine = str_replace('\\', '/', base_path());

        foreach ($candidats as $candidat) {
            $normalise = str_replace('\\', '/', $candidat);

            if (str_starts_with($normalise, $racine) && ! str_contains($normalise, '/vendor/') && ! str_contains($normalise, '/storage/framework/')) {
                return $this->cheminRelatif($candidat);
            }
        }

        return null;
    }

    private function cheminRelatif(string $chemin): string
    {
        return ltrim(str_replace(str_replace('\\', '/', base_path()), '', str_replace('\\', '/', $chemin)), '/');
    }

    // Erreurs serveur (5xx) ou client (4xx).
    public function estServeur(): bool
    {
        return $this->code >= 500;
    }

    // Nombre d'erreurs que l'administrateur n'a pas encore ouvertes, pour la pastille du menu.
    public static function nonVues(): int
    {
        return static::whereNull('vu_le')->count();
    }
}
