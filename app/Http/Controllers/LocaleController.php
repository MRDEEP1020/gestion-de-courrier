<?php

namespace App\Http\Controllers;

use App\Http\Middleware\SetLocale;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class LocaleController extends Controller
{
    // Bascule entre français et anglais, une langue inconnue étant simplement ignorée.
    public function __invoke(Request $request, string $locale): RedirectResponse
    {
        if (in_array($locale, SetLocale::LOCALES_DISPONIBLES, true)) {
            $request->session()->put('locale', $locale);
        }

        // Ne revient qu'à une page de GEC, pour éviter une redirection vers un autre site.
        $precedente = url()->previous();

        return redirect()->to(parse_url($precedente, PHP_URL_HOST) === $request->getHost() ? $precedente : route('home'));
    }
}
