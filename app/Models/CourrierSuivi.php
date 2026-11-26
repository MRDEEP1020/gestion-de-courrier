<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// Service qui suit un courrier après l'avoir transmis à un autre service.
class CourrierSuivi extends Model
{
    protected $table = 'courrier_suivis';

    const UPDATED_AT = null;

    protected $fillable = ['courrier_id', 'service_id', 'user_id'];

    public function courrier(): BelongsTo
    {
        return $this->belongsTo(Courrier::class);
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }
}
