<meta charset="utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />

<title>
    {{ filled($title ?? null) ? __($title).' - '.config('app.name', 'Laravel') : config('app.name', 'Laravel') }}
</title>

{{-- Icônes versionnées par leur date de modification : le navigateur oublie l'ancienne après un changement de logo. --}}
<link rel="icon" href="/favicon.ico?v={{ @filemtime(public_path('favicon.ico')) }}" sizes="any">
<link rel="icon" href="/favicon.svg?v={{ @filemtime(public_path('favicon.svg')) }}" type="image/svg+xml">
<link rel="apple-touch-icon" href="/apple-touch-icon.png?v={{ @filemtime(public_path('apple-touch-icon.png')) }}">
{{-- Rend GEC installable (PWA) et permet les notifications push. --}}
<link rel="manifest" href="/manifest.webmanifest?v={{ @filemtime(public_path('manifest.webmanifest')) }}">
<meta name="theme-color" content="#ffffff">
<meta name="csrf-token" content="{{ csrf_token() }}">
@auth
    {{-- Clé publique des notifications push ; sa présence signale aussi une session ouverte au script push. --}}
    <meta name="gec-push-cle" content="{{ config('webpush.vapid.public_key') }}">
@endauth


@auth
    @if (config('services.copie_poste.active'))
        {{-- Dit au script de copie à qui appartient la session et où lire la liste de ses fichiers. --}}
        <meta name="gec-copie-poste" content="{{ route('copie-poste.manifeste', absolute: false) }}" data-utilisateur="{{ auth()->id() }}">
    @endif
@endauth
@include('partials.traductions-js')
@vite(['resources/css/app.css', 'resources/js/app.js'])
{{-- Applique le thème clair par défaut. --}}
@php
    $apparenceCompte = in_array(auth()->user()?->apparence, ['light', 'dark', 'system'], true)
        ? auth()->user()->apparence
        : 'light';
@endphp
{{-- Ajoute le nonce de la politique de sécurité du contenu. --}}
<script nonce="{{ Vite::cspNonce() }}">
    (() => {
        const apparence = @js($apparenceCompte);

        try {
            if (apparence === 'system') {
                window.localStorage.removeItem('flux.appearance');
            } else {
                window.localStorage.setItem('flux.appearance', apparence);
            }
        } catch (e) {}
    })();
</script>
@fluxAppearance(['nonce' => Vite::cspNonce()])
