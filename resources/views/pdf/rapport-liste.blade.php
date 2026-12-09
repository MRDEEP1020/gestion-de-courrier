<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<title>{{ $entete['titre'] }}</title>
@php
    $marine = '#15296B'; $or = '#D4A72C';

    // Texte lisible avant tout (demande du 2026-11-30) : A4 en portrait, autant de pages que nécessaire.
    // Au-delà de sept colonnes, le tableau se resserre un peu pour tenir dans la largeur de la feuille.
    $texte = count($colonnes) > 7 ? 10.5 : 12;
@endphp
<style>
@include('pdf.partials.police')
    @page { margin: 24px 26px 40px; }
    body { font-family: 'Kumbh Sans', 'DejaVu Sans', sans-serif; font-size: 12.5px; color: #000; background: #FFFFFF; }
    table { width: 100%; border-collapse: collapse; }
    .bandeau { border-bottom: 4px solid {{ $or }}; }
    .bandeau td { vertical-align: middle; padding: 0 0 12px; }
    .bandeau .logo { width: 160px; padding-right: 16px; }
    .bandeau .logo img { height: 48px; }
    .bandeau .marque { font-size: 19px; font-weight: bold; color: {{ $marine }}; }
    .bandeau .droite { text-align: right; font-size: 12.5px; color: #404040; line-height: 1.5; }
    h1 { font-size: 22px; color: {{ $marine }}; margin: 14px 0 8px; padding-bottom: 5px; border-bottom: 2px solid {{ $or }}; }
    .infos td { background: #FAF7F0; border: 1px solid #EAE1CE; padding: 7px 10px; width: 25%; vertical-align: top; }
    .infos .l { font-size: 10.5px; text-transform: uppercase; letter-spacing: .5px; color: #404040; }
    .infos .v { font-size: 13.5px; font-weight: bold; margin-top: 2px; }
    .liste { margin-top: 12px; }
    .liste th { background: {{ $marine }}; color: #FFFFFF; text-align: left; padding: 7px 4px; font-size: {{ $texte - 1.5 }}px; text-transform: uppercase; }
    .liste td { padding: 5px 4px; font-size: {{ $texte }}px; border-bottom: 1px solid #EEE7D6; vertical-align: top; }
    .liste tr { page-break-inside: avoid; }
    /* La référence (GEC-2026-044, ACC-2026-001) reste sur une ligne : le tiret la coupait en deux. */
    .liste td:first-child { white-space: nowrap; }
    .liste tr:nth-child(even) td { background: #FAF7F0; }
    .totaux td { background: #EEF3FF; border-left: 4px solid {{ $marine }}; text-align: center; padding: 8px 4px; }
    .totaux .v { font-size: 23px; font-weight: bold; }
    .totaux .l { font-size: 11px; text-transform: uppercase; color: #404040; }
    .note { color: #404040; font-size: 12px; margin-top: 8px; }
    .pied { position: fixed; bottom: -26px; left: 0; right: 0; text-align: center; font-size: 10.5px; color: #64748B; }
    .pied .page:after { content: counter(page); }
</style>
</head>
<body>
    {{-- Bandeau et pied modifiables dans Paramètres › Modèles de documents (le numéro de page est ajouté après le pied). --}}
    <div class="pied">{{ \App\Models\Parametre::texteDocument('rapport', 'pied', ['titre' => $entete['titre']]) }} · {{ __('Page') }} <span class="page"></span></div>

    <table class="bandeau"><tr>
        <td class="logo"><img src="{{ public_path('images/nsia-logo-clair.png') }}" alt="NSIA Assurances"></td>
        <td class="marque">{{ \App\Models\Parametre::texteDocument('rapport', 'marque') }}</td>
        <td class="droite">{{ __('Généré par') }} {{ $entete['par'] }}<br>{{ $entete['le'] }}</td>
    </tr></table>

    <h1>{{ mb_strtoupper($entete['titre']) }}</h1>

    <table class="infos"><tr>
        <td><div class="l">{{ __('Période') }}</div><div class="v">{{ $entete['periode'] }}</div></td>
        <td><div class="l">{{ __('Service') }}</div><div class="v">{{ $entete['service'] }}</div></td>
        <td><div class="l">{{ __('Autres filtres') }}</div><div class="v">{{ $entete['filtres'] ?: __('Aucun') }}</div></td>
        <td><div class="l">{{ __('Date de génération') }}</div><div class="v">{{ $entete['le'] }}</div></td>
    </tr></table>

    <table class="totaux" style="margin-top: 10px"><tr>
        @foreach ($totaux as [$libelle, $valeur, $couleur])
            <td><div class="v" @if ($couleur) style="color: {{ $couleur }}" @endif>{{ $valeur }}</div><div class="l">{{ $libelle }}</div></td>
        @endforeach
    </tr></table>

    <table class="liste">
        <thead><tr>
            @foreach ($colonnes as $col)<th>{{ $col }}</th>@endforeach
        </tr></thead>
        <tbody>
            @forelse ($lignes as $ligne)
                @php $retard = collect($ligne)->contains(fn ($c) => is_string($c) && str_ends_with($c, mb_strtoupper(__('En retard')))); @endphp
                <tr>@foreach ($ligne as $i => $cellule)<td @if ($colonnes[$i] === __('Objet')) style="width: {{ count($colonnes) > 7 ? 21 : 28 }}%" @elseif ($retard && $colonnes[$i] === __('Échéance')) style="color: #DC2626; font-weight: bold" @endif>{{ $cellule !== null && $cellule !== '' ? \Illuminate\Support\Str::limit((string) $cellule, 90) : '—' }}</td>@endforeach</tr>
            @empty
                <tr><td colspan="{{ count($colonnes) }}" style="text-align: center; padding: 14px">{{ __('Aucun courrier ne correspond à ces critères.') }}</td></tr>
            @endforelse
        </tbody>
    </table>

    @if ($tronque)
        <p class="note">{{ __('Seuls les :n courriers les plus récents sont listés ; affinez les critères ou utilisez l\'export Excel pour tout obtenir.', ['n' => $limite]) }}</p>
    @endif
</body>
</html>
