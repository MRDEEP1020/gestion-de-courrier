<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// Transfert d'un courrier vers un service par l'accueil, que le service accepte ou refuse, avant la remise de l'original.
class TransfertService extends Model
{
    public const EN_ATTENTE = 'en_attente';

    public const ACCEPTE = 'accepte';

    public const REFUSE = 'refuse';

    protected $table = 'transferts_service';

    // Charge la valeur par défaut de la base, que create() ne relit pas.
    protected $attributes = [
        'statut' => self::EN_ATTENTE,
    ];

    protected $fillable = [
        'courrier_id',
        'service_id',
        'transfere_par_id',
        'statut',
        'decide_par_id',
        'decide_le',
        'motif_refus',
        'numero_decharge',
        'original_remis_par_id',
        'original_remis_le',
        // Signature électronique de la réception de l'original.
        'reception_signee_par_id',
        'reception_signee_le',
    ];

    protected function casts(): array
    {
        return [
            'decide_le' => 'datetime',
            'original_remis_le' => 'datetime',
            'reception_signee_le' => 'datetime',
        ];
    }

    public function courrier(): BelongsTo
    {
        return $this->belongsTo(Courrier::class);
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    public function transferePar(): BelongsTo
    {
        return $this->belongsTo(User::class, 'transfere_par_id');
    }

    public function decidePar(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decide_par_id');
    }

    public function originalRemisPar(): BelongsTo
    {
        return $this->belongsTo(User::class, 'original_remis_par_id');
    }

    public function receptionSigneePar(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reception_signee_par_id');
    }

    public function estAccepte(): bool
    {
        return $this->statut === self::ACCEPTE;
    }

    public function estRefuse(): bool
    {
        return $this->statut === self::REFUSE;
    }

    // Donne le numéro de décharge, attribué seulement à l'acceptation d'un transfert.
    public function genererNumeroDecharge(): string
    {
        return Parametre::actuel()->formaterNumeroDecharge($this->id);
    }
}
