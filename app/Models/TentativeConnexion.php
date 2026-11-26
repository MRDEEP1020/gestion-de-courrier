<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TentativeConnexion extends Model
{
    protected $table = 'tentatives_connexion';

    const UPDATED_AT = null;

    public const REUSSIE = 'reussie';

    public const ECHEC = 'echec';

    public const BLOQUEE = 'bloquee';

    public const DEBLOQUEE = 'debloquee';

    public const RESULTATS = [
        self::REUSSIE => 'Connexion réussie',
        self::ECHEC => 'Échec (mauvais identifiants)',
        self::BLOQUEE => 'Refusée : compte bloqué',
        self::DEBLOQUEE => 'Déblocage par un administrateur',
    ];

    protected $fillable = ['email', 'user_id', 'resultat', 'ip', 'navigateur'];

    public function utilisateur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
