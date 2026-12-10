<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

// Refuse qu'une image ou un fichier de données s'ouvre seul dans un onglet (navigation directe depuis la barre d'adresse) :
// l'application les charge toujours depuis ses pages (image, fetch), jamais comme une page.
// Le navigateur annonce la destination dans Sec-Fetch-Dest ; sans cet en-tête (anciens navigateurs, tests), rien n'est refusé.
class RefuserNavigationDirecte
{
    public function handle(Request $request, Closure $next): Response
    {
        if (in_array($request->header('Sec-Fetch-Dest'), ['document', 'iframe', 'frame', 'embed', 'object'], true)) {
            abort(404);
        }

        return $next($request);
    }
}
