<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>Accusé de réception {{ $courrier->numero_reference }}</title>
    <style>
@include('pdf.partials.police')
        body { font-family: 'Kumbh Sans', 'DejaVu Sans', sans-serif; font-size: 15px; color: #1a1a1a; }
        h1 { font-size: 24px; margin: 0 0 4px; }
        .reference { font-size: 18px; color: #444; margin: 0 0 24px; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 20px; }
        td { padding: 8px 4px; vertical-align: top; border-bottom: 1px solid #e0e0e0; }
        td.label { width: 40%; color: #666; text-transform: uppercase; font-size: 12.5px; }
        .mention { display: inline-block; margin-top: 8px; padding: 4px 10px; border: 1px solid #1a1a1a; font-weight: bold; text-transform: uppercase; }
        .footer { margin-top: 40px; font-size: 12.5px; color: #888; }
        .logo { height: 54px; margin-bottom: 18px; }
    </style>
</head>
<body>
    <img class="logo" src="{{ public_path('images/nsia-logo-clair.png') }}" alt="NSIA Assurances">
    {{-- Titre, mention et pied modifiables dans Paramètres › Modèles de documents. --}}
    <h1>{{ \App\Models\Parametre::texteDocument('accuse_reception', 'titre') }}</h1>
    <p class="reference">Référence : <strong>{{ $courrier->numero_reference }}</strong></p>

    {{-- Reste volontairement minimal : ni objet, ni extrait, ni scan, ni historique. --}}
    <table>
        <tr>
            <td class="label">Date/heure d'enregistrement</td>
            <td>{{ $courrier->created_at->format('d/m/Y à H:i') }}</td>
        </tr>
        <tr>
            <td class="label">Nom visible sur l'enveloppe</td>
            <td>{{ $courrier->destinataire ?: '-' }}</td>
        </tr>
        <tr>
            <td class="label">Enregistré par</td>
            <td>{{ $auteur?->name ?? '-' }}</td>
        </tr>
    </table>

    <p><span class="mention">{{ \App\Models\Parametre::texteDocument('accuse_reception', 'mention', ['niveau' => $courrier->confidentialite]) }}</span></p>

    <p class="footer">{{ \App\Models\Parametre::texteDocument('accuse_reception', 'pied') }}</p>
</body>
</html>
