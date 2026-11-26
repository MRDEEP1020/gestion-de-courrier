<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

// Gère la photo de profil facultative, stockée sur le disque cloud sans historique ni copie de secours.
class AvatarService
{
    public function televerser(User $user, UploadedFile $fichier): string
    {
        $ancienChemin = $user->photo_path;

        $extension = $fichier->getClientOriginalExtension();
        $chemin = sprintf('avatars/%d/%s.%s', $user->id, Str::uuid(), $extension);

        Storage::disk('s3')->putFileAs(dirname($chemin), $fichier, basename($chemin));

        $user->update(['photo_path' => $chemin]);

        if ($ancienChemin && Storage::disk('s3')->exists($ancienChemin)) {
            Storage::disk('s3')->delete($ancienChemin);
        }

        return $chemin;
    }

    // Retire la photo et supprime son fichier, l'utilisateur retrouvant ses initiales.
    public function supprimer(User $user): void
    {
        $ancienChemin = $user->photo_path;

        if ($ancienChemin === null) {
            return;
        }

        $user->update(['photo_path' => null]);

        if (Storage::disk('s3')->exists($ancienChemin)) {
            Storage::disk('s3')->delete($ancienChemin);
        }
    }
}
