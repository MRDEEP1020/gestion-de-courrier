<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\FilesystemException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class UtilisateurPhotoController extends Controller
{
    // Sert la photo d'un utilisateur depuis l'application, car le stockage est privé, à toute personne connectée.
    public function __invoke(User $user): StreamedResponse
    {
        // Tire le type de l'image d'une liste fermée, jamais du fichier stocké.
        $type = match (strtolower(pathinfo((string) $user->photo_path, PATHINFO_EXTENSION))) {
            'jpg', 'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            default => null,
        };

        if ($type === null) {
            throw new NotFoundHttpException;
        }

        try {
            if (! Storage::disk('s3')->exists($user->photo_path)) {
                Log::warning('Photo de profil introuvable sur le stockage', ['user_id' => $user->id, 'photo_path' => $user->photo_path]);

                throw new NotFoundHttpException;
            }

            // Permet la mise en cache, car le chemin change à chaque nouvelle photo.
            return Storage::disk('s3')->response($user->photo_path, null, [
                'Cache-Control' => 'private, max-age=86400',
                'Vary' => 'Sec-Fetch-Dest',
                'Content-Type' => $type,
            ]);
        } catch (FilesystemException $e) {
            Log::error('Stockage S3 injoignable lors de l\'affichage d\'une photo de profil', ['user_id' => $user->id, 'exception' => $e->getMessage()]);

            throw new NotFoundHttpException;
        }
    }
}
