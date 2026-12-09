<?php

namespace App\Models;

use App\Concerns\EcritureSeule;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Request;
use Throwable;

// Journal des consultations : qui a ouvert, prévisualisé ou imprimé un document, et quand.
class CourrierConsultation extends Model
{
    use EcritureSeule;

    const UPDATED_AT = null;

    // Garde les libellés de téléchargement pour les anciennes lignes, la consultation se faisant désormais en aperçu.
    public const ACTIONS = [
        'fiche' => 'Fiche consultée',
        'apercu' => 'Document consulté',
        'apercu_piece_jointe' => 'Pièce jointe consultée',
        'telechargement' => 'Document téléchargé',
        'telechargement_pdfa' => 'Copie d\'archive (PDF/A) téléchargée',
        'piece_jointe' => 'Pièce jointe téléchargée',
        'impression' => 'Bordereau ou accusé imprimé',
        'copie_poste' => 'Copie sur son ordinateur (fichier qu\'il a ajouté)',
    ];

    public const SECONDES_REGROUPEMENT = 60;

    protected $fillable = ['courrier_id', 'user_id', 'action', 'piece_jointe_id', 'ip', 'navigateur'];

    public function courrier(): BelongsTo
    {
        return $this->belongsTo(Courrier::class);
    }

    public function utilisateur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function libelle(): string
    {
        return __(self::ACTIONS[$this->action] ?? $this->action);
    }

    // Inscrit la consultation au plus une fois par minute, sans qu'un échec du journal bloque l'utilisateur.
    public static function enregistrer(int $courrierId, string $action, ?int $pieceJointeId = null): void
    {
        try {
            $cle = 'gec.consultation.'.implode('.', [Auth::id() ?? 0, $courrierId, $action, $pieceJointeId ?? 0]);

            if (! Cache::add($cle, true, self::SECONDES_REGROUPEMENT)) {
                return;
            }

            self::create([
                'courrier_id' => $courrierId,
                'user_id' => Auth::id(),
                'action' => $action,
                'piece_jointe_id' => $pieceJointeId,
                'ip' => Request::ip(),
                'navigateur' => mb_substr((string) Request::userAgent(), 0, 255),
            ]);
        } catch (Throwable $e) {
            report($e);
        }
    }
}
