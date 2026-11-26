<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use NotificationChannels\WebPush\PushSubscription;

// Abonnements aux notifications push (PWA) de l'appareil courant, pour la personne connectée.
// Le push est toujours actif : chaque navigateur autorisé s'abonne tout seul, un bandeau invite les autres à l'autoriser.
class AbonnementPushController extends Controller
{
    // Enregistre l'appareil : ses notifications GEC s'afficheront même onglet fermé.
    public function store(Request $request): JsonResponse
    {
        $donnees = $request->validate([
            'endpoint' => ['required', 'string', 'url', 'starts_with:https://', 'max:1024'],
            'keys.p256dh' => ['required', 'string', 'max:255'],
            'keys.auth' => ['required', 'string', 'max:255'],
            'encodage' => ['nullable', 'in:aesgcm,aes128gcm'],
        ]);

        $request->user()->updatePushSubscription(
            $donnees['endpoint'],
            $donnees['keys']['p256dh'],
            $donnees['keys']['auth'],
            $donnees['encodage'] ?? 'aes128gcm',
        );

        return response()->json(['actif' => true]);
    }

    // Retire l'appareil des notifications push de la personne.
    public function destroy(Request $request): JsonResponse
    {
        $donnees = $request->validate(['endpoint' => ['required', 'string', 'max:1024']]);

        $request->user()->deletePushSubscription($donnees['endpoint']);

        return response()->json(['actif' => false]);
    }

    // Vérifie à chaque page que l'abonnement du navigateur appartient bien à la personne connectée.
    // Sur un poste partagé, celui d'une autre personne est supprimé : le navigateur se réabonne alors pour la personne connectée.
    public function verifier(Request $request): JsonResponse
    {
        $donnees = $request->validate(['endpoint' => ['required', 'string', 'max:1024']]);
        $abonnement = PushSubscription::findByEndpoint($donnees['endpoint']);

        if ($abonnement && $request->user()->ownsPushSubscription($abonnement)) {
            return response()->json(['actif' => true]);
        }

        $abonnement?->delete();

        return response()->json(['actif' => false]);
    }
}
