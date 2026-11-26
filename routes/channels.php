<?php

use App\Models\Courrier;
use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

// Ouvre à chaque utilisateur son canal privé, utilisé aussi pour la fin de l'OCR de ses brouillons.
Broadcast::channel('App.Models.User.{id}', function ($user, $id) {
    return (int) $user->id === (int) $id;
});

// Ouvre le canal d'un courrier à qui peut le consulter.
Broadcast::channel('courrier.{courrierId}', function (User $user, int $courrierId) {
    $courrier = Courrier::with('service')->find($courrierId);

    return $courrier !== null && $user->can('view', $courrier);
});
