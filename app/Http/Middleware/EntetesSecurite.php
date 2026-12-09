<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

// Ajoute les en-têtes de sécurité à toutes les réponses : pas de cadre, politique de contenu stricte avec nonce, et protections du navigateur.
class EntetesSecurite
{
    public function handle(Request $request, Closure $next): Response
    {
        Vite::useCspNonce();

        $response = $next($request);

        // Seuls le PDF d'un rapport (page « visionneuse ») et celui d'une décharge (page « Voir la décharge ») s'affichent dans un cadre,
        // et seulement depuis GEC lui-même.
        $cadreAutorise = $request->routeIs('rapports.pdf.fichier', 'transferts.decharge');

        $response->headers->set('X-Frame-Options', $cadreAutorise ? 'SAMEORIGIN' : 'DENY');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=(), usb=()');
        $response->headers->set('Cross-Origin-Opener-Policy', 'same-origin');
        $response->headers->set('X-Permitted-Cross-Domain-Policies', 'none');
        $response->headers->set('Content-Security-Policy', $this->politique($request, $response));

        // Laisse PHP annoncer sa version, à désactiver aussi en production.
        if (! headers_sent()) {
            header_remove('X-Powered-By');
        }

        return $response;
    }

    private function politique(Request $request, Response $response): string
    {
        $type = $response->headers->get('Content-Type');

        // N'applique que l'interdiction de cadre aux PDF, images et réponses Livewire.
        if ($type !== null && ! str_contains($type, 'text/html')) {
            return $request->routeIs('rapports.pdf.fichier', 'transferts.decharge') ? "frame-ancestors 'self'" : "frame-ancestors 'none'";
        }

        [$vite, $viteWs] = $this->serveurVite();

        $directives = [
            'default-src' => ["'self'"],
            'script-src' => ["'self'", "'nonce-".Vite::cspNonce()."'", "'unsafe-eval'", ...$vite],
            'style-src' => ["'self'", "'unsafe-inline'", ...$vite],
            'img-src' => ["'self'", 'data:', 'blob:'],
            'font-src' => ["'self'", 'data:', ...$vite],
            'connect-src' => ["'self'", ...$this->tempsReel($request), ...$vite, ...$viteWs],
            'worker-src' => ["'self'", 'blob:'],
            'object-src' => ["'none'"],
            'base-uri' => ["'self'"],
            'form-action' => ["'self'"],
            'frame-ancestors' => ["'none'"],
        ];

        if (config('app.force_https')) {
            $directives['upgrade-insecure-requests'] = [];
        }

        return implode('; ', array_map(
            fn (string $nom, array $sources) => trim($nom.' '.implode(' ', array_unique($sources))),
            array_keys($directives),
            $directives,
        ));
    }

    // Autorise Reverb par l'adresse de la page ou directement par son hôte et son port.
    private function tempsReel(Request $request): array
    {
        $sources = ['wss://'.$request->getHttpHost(), 'ws://'.$request->getHttpHost()];
        $reverb = config('broadcasting.connections.reverb.options', []);

        if (filled($reverb['host'] ?? null)) {
            $schema = ($reverb['scheme'] ?? 'https') === 'https' ? 'wss' : 'ws';
            $sources[] = "{$schema}://{$reverb['host']}:{$reverb['port']}";
        }

        // Autorise les serveurs de Pusher quand c'est lui qui diffuse (websocket, puis repli HTTP).
        if (config('broadcasting.default') === 'pusher' && filled($cluster = config('broadcasting.connections.pusher.options.cluster'))) {
            array_push($sources, "wss://ws-{$cluster}.pusher.com", "https://sockjs-{$cluster}.pusher.com");
        }

        return $sources;
    }

    // Autorise le serveur Vite en développement, jamais en production.
    private function serveurVite(): array
    {
        if (! Vite::isRunningHot()) {
            return [[], []];
        }

        $url = rtrim(trim((string) file_get_contents(Vite::hotFile())), '/');

        return $url === '' ? [[], []] : [[$url], [preg_replace('#^http#', 'ws', $url)]];
    }
}
