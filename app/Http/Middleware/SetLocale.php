<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Symfony\Component\HttpFoundation\Response;

class SetLocale
{
    // Applique la langue choisie (session, sinon compte de la personne), avec le français par défaut.
    public const LOCALES_DISPONIBLES = ['fr', 'en'];

    public function handle(Request $request, Closure $next): Response
    {
        $locale = $request->session()->get('locale') ?? $request->user()?->langue ?? config('app.locale');

        if (! in_array($locale, self::LOCALES_DISPONIBLES, true)) {
            $locale = config('app.locale');
        }

        App::setLocale($locale);

        return $next($request);
    }
}
