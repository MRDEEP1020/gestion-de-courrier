{{-- Page autour du PDF d'un rapport : donne à l'onglet le logo NSIA et le titre du rapport, et affiche le PDF en plein écran. --}}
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
    <meta name="theme-color" content="#15296B">
    <style nonce="{{ Vite::cspNonce() }}">
        html, body { margin: 0; height: 100%; background: #525659; }
        iframe { display: block; width: 100%; height: 100%; border: 0; }
    </style>
</head>
<body>
    <iframe src="{{ $fichier }}" title="{{ $titre }}"></iframe>
</body>
</html>
