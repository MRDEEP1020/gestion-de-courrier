{{-- Page autour du PDF d'un rapport ou d'une décharge : donne à l'onglet le logo NSIA et le titre du rapport, et affiche le PDF sous une barre portant le bouton « Fermer ». --}}
{{-- Rafraîchir cette page (F5) recharge le cadre, donc régénère le PDF avec les données du moment. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $titre }} - {{ config('app.name', 'GEC') }}</title>
    <link rel="icon" href="/favicon.ico?v={{ @filemtime(public_path('favicon.ico')) }}" sizes="any">
    <link rel="icon" href="/favicon.svg?v={{ @filemtime(public_path('favicon.svg')) }}" type="image/svg+xml">
    <link rel="apple-touch-icon" href="/apple-touch-icon.png?v={{ @filemtime(public_path('apple-touch-icon.png')) }}">
    <meta name="theme-color" content="#465FFF">
    <style nonce="{{ Vite::cspNonce() }}">
        html, body { margin: 0; height: 100%; background: #525659; }
        body { display: flex; flex-direction: column; font-family: system-ui, sans-serif; }
        header { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 10px 16px; background: #fff; border-bottom: 1px solid #e5e7eb; }
        header span { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; font-size: 15px; font-weight: 600; color: #1e2939; }
        button { flex-shrink: 0; display: inline-flex; align-items: center; gap: 8px; padding: 9px 18px; border: 0; border-radius: 10px; background: #465fff; color: #fff; font: inherit; font-size: 14px; font-weight: 600; cursor: pointer; }
        button:hover { background: #3641f5; }
        button:focus-visible { outline: 3px solid #9cb9ff; outline-offset: 2px; }
        iframe { display: block; flex: 1; width: 100%; border: 0; }
    </style>
</head>
<body>
    <header>
        <span>{{ $titre }}</span>
        <button type="button" id="fermer" data-retour="{{ $retour }}"><span aria-hidden="true" style="color: inherit">&times;</span> {{ __('Fermer') }}</button>
    </header>
    <iframe src="{{ $fichier }}" title="{{ $titre }}"></iframe>
    <script nonce="{{ Vite::cspNonce() }}">
        // Ferme l'onglet ; si le navigateur le refuse (adresse ouverte à la main), revient à la page d'origine.
        document.getElementById('fermer').addEventListener('click', function () {
            const retour = this.dataset.retour;
            window.close();
            setTimeout(function () { window.location.href = retour; }, 300);
        });
    </script>
</body>
</html>
