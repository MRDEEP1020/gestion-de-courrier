<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// Durée de conservation d'un type de document, avec la durée par défaut des paramètres pour les types absents.
class DureeConservation extends Model
{
    protected $table = 'durees_conservation';

    protected $fillable = ['type_document', 'annees'];
}
