<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class NumeroSequence extends Model
{
    // Compteur de numéros de référence, global et par année.
    protected $fillable = ['annee', 'dernier_numero'];
}
