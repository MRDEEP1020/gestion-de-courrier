<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<title>{{ $entete['titre'] }}</title>
@php
    $marine = '#15296B'; $or = '#D4A72C'; $rouge = '#DC2626';

    // Une seule page A4 (demande du 2026-11-26) : le texte est le plus grand possible, et se resserre quand il y a
    // beaucoup de lignes. [taille du texte, marge des cellules, longueur maximale de l'objet, hauteur du bandeau et des chiffres].
    $n = count($lignes);
    [$taille, $marge, $longueurObjet, $echelle] = match (true) {
        $n <= 8 => [10, 6, 90, 1.0],
        $n <= 14 => [9, 4.5, 70, 0.92],
        $n <= 20 => [8, 3.5, 55, 0.84],
        $n <= 28 => [7, 2.5, 50, 0.76],
        $n <= 34 => [6.4, 1.5, 45, 0.7],
        $n <= 46 => [5.6, 0.7, 38, 0.6],
        default => [5.2, 0.5, 34, 0.55],
    };
@endphp
<style>
@include('pdf.partials.police')
    @page { margin: 22px 22px 34px; }
    body { font-family: 'Kumbh Sans', 'DejaVu Sans', sans-serif; font-size: {{ $taille }}px; color: #000; background: #FFFFFF; }
    table { width: 100%; border-collapse: collapse; }
    .bandeau { background: {{ $marine }}; color: #FFFFFF; padding: {{ round(12 * $echelle) }}px 16px; border-bottom: 4px solid {{ $or }}; }
    .bandeau td { color: #FFFFFF; vertical-align: middle; }
    .bandeau .marque { font-size: {{ round(18 * $echelle + 2) }}px; font-weight: bold; }
    .bandeau .logo { width: 90px; padding-right: 10px; }
    .bandeau .logo img { height: {{ round(40 * $echelle) }}px; }
    .bandeau .droite { text-align: right; font-size: {{ max(7, $taille) }}px; color: #DCE3F5; line-height: 1.5; }
    h1 { font-size: {{ round(19 * $echelle + 1) }}px; color: {{ $marine }}; margin: {{ round(14 * $echelle) }}px 0 6px; padding-bottom: 5px; border-bottom: 2px solid {{ $or }}; }
    .infos td { background: #FAF7F0; border: 1px solid #EAE1CE; padding: {{ round(7 * $echelle) }}px 10px; width: 25%; }
    .infos .l { font-size: {{ max(6.5, $taille - 1.5) }}px; text-transform: uppercase; letter-spacing: .6px; color: #404040; }
    .infos .v { font-size: {{ $taille + 1.5 }}px; font-weight: bold; margin-top: 2px; }
    .liste { margin-top: {{ round(10 * $echelle) }}px; }
    .liste th { background: {{ $marine }}; color: #FFFFFF; text-align: left; padding: {{ $marge + 1 }}px 5px; font-size: {{ max(6, $taille - 1.5) }}px; text-transform: uppercase; }
    .liste td { padding: {{ $marge }}px 5px; border-bottom: 1px solid #EEE7D6; vertical-align: top; }
    /* La référence (GEC-2026-044, ACC-2026-001) reste sur une ligne : le tiret la coupait en deux. */
    .liste td:first-child { white-space: nowrap; }
    .liste tr:nth-child(even) td { background: #FAF7F0; }
    .totaux td { background: #EEF3FF; border-left: 4px solid {{ $marine }}; text-align: center; padding: {{ round(9 * $echelle) }}px 4px; }
    .totaux .v { font-size: {{ round(20 * $echelle) }}px; font-weight: bold; }
    .totaux .l { font-size: {{ max(6.5, $taille - 1.5) }}px; text-transform: uppercase; color: #404040; }
    .note { color: #404040; font-size: {{ $taille }}px; margin-top: 6px; }
    .pied { position: fixed; bottom: -24px; left: 0; right: 0; text-align: center; font-size: {{ max(6.5, $taille - 1.5) }}px; color: #64748B; }
    .pied .page:after { content: counter(page); }
</style>
</head>
<body>
    {{-- Bandeau et pied modifiables dans Paramètres › Modèles de documents (le numéro de page est ajouté après le pied). --}}
    <div class="pied">{{ \App\Models\Parametre::texteDocument('rapport', 'pied', ['titre' => $entete['titre']]) }} · {{ __('Page') }} <span class="page"></span></div>

    <table class="bandeau"><tr>
        <td class="logo"><img src="{{ public_path('images/nsia-logo-hd.png') }}" alt="NSIA Assurances"></td>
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
                <tr>@foreach ($ligne as $i => $cellule)<td @if ($colonnes[$i] === __('Objet')) style="width: 28%" @elseif ($retard && $colonnes[$i] === __('Échéance')) style="color: #DC2626; font-weight: bold" @endif>{{ $cellule !== null && $cellule !== '' ? \Illuminate\Support\Str::limit((string) $cellule, $longueurObjet) : '—' }}</td>@endforeach</tr>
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
