<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

// Redirige le http vers le https et ajoute l'en-tête HSTS à chaque réponse https.
class ForcerHttps
{
    public const HSTS = 'max-age=31536000; includeSubDomains';

    public function handle(Request $request, Closure $next): Response
    {
        if (! config('app.force_https')) {
            return $next($request);
        }

        if (! $request->secure()) {
            // Utilise le code 308 pour qu'un formulaire envoyé soit renvoyé tel quel.
            return redirect()->to('https://'.$request->getHttpHost().$request->getRequestUri(), $request->isMethodSafe() ? 301 : 308);
        }

        $response = $next($request);
        $response->headers->set('Strict-Transport-Security', self::HSTS);

        return $response;
    }
}
