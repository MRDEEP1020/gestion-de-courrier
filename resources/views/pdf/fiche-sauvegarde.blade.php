<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>{{ $courrier->numero_reference }}</title>
    <style>
@include('pdf.partials.police')
        body { font-family: 'Kumbh Sans', 'DejaVu Sans', sans-serif; font-size: 14.5px; color: #1a1a1a; }
        h1 { font-size: 22px; margin: 0 0 4px; }
        .reference { font-size: 17px; color: #444; margin: 0 0 24px; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 20px; }
        td { padding: 6px 4px; vertical-align: top; border-bottom: 1px solid #e0e0e0; }
        td.label { width: 32%; color: #666; text-transform: uppercase; font-size: 12px; }
        h2 { font-size: 14px; margin: 16px 0 6px; text-transform: uppercase; color: #666; }
        ul { margin: 0; padding-left: 18px; }
        li { margin-bottom: 3px; }
        .footer { margin-top: 32px; font-size: 12px; color: #888; }
        .logo { height: 50px; margin-bottom: 16px; }
    </style>
</head>
<body>
    {{-- Donne en première page ce qu'est le courrier et ce que contient le PDF, pour le retrouver sans l'application. --}}
    <img class="logo" src="{{ public_path('images/nsia-logo-clair.png') }}" alt="NSIA Assurances">
    <h1>GEC - Copie de secours</h1>
    <p class="reference">Référence : <strong>{{ $courrier->numero_reference }}</strong></p>

    <table>
        @foreach ($lignes as $libelle => $valeur)
            <tr>
                <td class="label">{{ $libelle }}</td>
                <td>{{ $valeur }}</td>
            </tr>
        @endforeach
    </table>

    <h2>Pages suivantes</h2>
    @if ($inclus === [])
        <p>Aucune.</p>
    @else
        <ul>
            @foreach ($inclus as $element)
                <li>{{ $element }}</li>
            @endforeach
        </ul>
    @endif

    @if ($horsPdf !== [])
        <h2>Pièces jointes à ouvrir dans la copie « Tout (passe-partout) »</h2>
        <ul>
            @foreach ($horsPdf as $element)
                <li>{{ $element }}</li>
            @endforeach
        </ul>
    @endif

    @if ($absents !== [])
        <h2>Introuvables sur le stockage au moment de la copie</h2>
        <ul>
            @foreach ($absents as $element)
                <li>{{ $element }}</li>
            @endforeach
        </ul>
    @endif

    <p class="footer">Copie faite le {{ now()->format('d/m/Y à H:i') }}. Ce PDF s'ouvre avec le mot de passe de sauvegarde de son titulaire, en lecture seule (impression et copie bloquées), ou avec le passe-partout.</p>
</body>
</html>
