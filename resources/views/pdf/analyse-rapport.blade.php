<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<title>{{ __('Analyse et rapport GEC') }}</title>
@php
    $marine = '#15296B'; $or = '#D4A72C'; $bleu = '#2563EB'; $vert = '#16A34A'; $rouge = '#DC2626'; $ambre = '#F59E0B'; $ardoise = '#64748B';
    $teintes = [$marine, $or, $bleu, '#94A3B8', '#0EA5E9', '#B45309', $vert, '#7C3AED'];
    $graphes = collect($sections)->where('graphique', true)->values();
    $tableaux = collect($sections)->reject(fn ($s) => $s['graphique'] ?? false)->values();
    $kpis = [
        [__('Total courriers'), $chiffres['total'], $marine],
        [__('Courriers reçus'), $chiffres['recus'], $bleu],
        [__('Courriers sortants'), $chiffres['sortants'], $or],
        [__('En retard'), $chiffres['retard'], $chiffres['retard'] ? $rouge : $vert],
        [__('En attente'), $chiffres['attente'], $ambre],
        [__('Délai moyen de traitement'), $delai['jours'] !== null ? $delai['jours'].' j' : '—', $marine],
        [__('Terminés cette semaine'), $chiffres['terminesSemaine'], $vert],
        [__('Courriers urgents'), $chiffres['urgents'], $chiffres['urgents'] ? $rouge : $vert],
        [__('Total archivés'), $chiffres['archives'], $ardoise],
    ];
@endphp
<style>
@include('pdf.partials.police')
    @page { margin: 28px 30px 44px; }
    body { font-family: 'Kumbh Sans', 'DejaVu Sans', sans-serif; font-size: 9px; color: #000; background: #FFFFFF; }
    .bandeau { background: {{ $marine }}; color: #FFFFFF; padding: 16px 20px; border-bottom: 4px solid {{ $or }}; }
    .bandeau h1 { font-size: 19px; margin: 0 0 4px; }
    .bandeau p { margin: 0; color: #DCE3F5; font-size: 9px; line-height: 1.5; }
    .bandeau td { vertical-align: middle; }
    .bandeau .logo { width: 92px; padding-right: 14px; }
    .bandeau .logo img { height: 40px; }
    h2 { font-size: 12px; color: {{ $marine }}; margin: 20px 0 8px; padding-left: 7px; border-left: 4px solid {{ $or }}; }
    table { width: 100%; border-collapse: collapse; }
    .carte { background: #FAF7F0; padding: 9px 10px; border: 1px solid #EAE1CE; }
    .carte .l { font-size: 7px; text-transform: uppercase; letter-spacing: .6px; color: #404040; }
    .carte .v { font-size: 20px; font-weight: bold; margin-top: 3px; }
    .espace { width: 8px; }
    .graphe { border: 1px solid #EAE1CE; padding: 10px 12px; vertical-align: top; }
    .graphe h3 { font-size: 8px; text-transform: uppercase; letter-spacing: .6px; margin: 0 0 8px; color: #000; }
    .piste { background: #EEF1F6; height: 8px; }
    .barre { height: 8px; }
    .empile td { height: 10px; padding: 0; border: 0; }
    td.c { padding: 3px 4px 3px 0; font-size: 8px; }
    td.val { text-align: right; font-weight: bold; padding-left: 5px; font-size: 8px; }
    .tableau th { text-align: left; background: #F3EDE0; color: #404040; padding: 4px 6px; border-bottom: 1px solid #EAE1CE; }
    .tableau td { padding: 4px 6px; border-bottom: 1px solid #EEE7D6; }
    .tableau td.n, .tableau th.n { text-align: right; }
    .section { page-break-inside: avoid; }
    .note { color: #404040; font-size: 8px; margin-top: 6px; }
    .pied { position: fixed; bottom: -28px; left: 0; right: 0; text-align: center; font-size: 7px; color: #64748B; }
    .pied .page:after { content: counter(page); }
</style>
</head>
<body>
    <div class="pied">GEC · {{ __('Analyse et rapport') }} · {{ $entete['le'] }} · {{ __('Page') }} <span class="page"></span></div>

    <div class="bandeau"><table><tr>
        <td class="logo"><img src="{{ public_path('images/nsia-logo-hd.png') }}" alt="NSIA Assurances"></td>
        <td>
            <h1>{{ __('Analyse et rapport GEC') }}</h1>
            <p>{{ __('Période') }} : {{ $entete['periode'] }} · {{ __('Service') }} : {{ $entete['service'] }} · {{ __('Autres filtres') }} : {{ $entete['filtres'] ?: __('Aucun') }}<br>
                {{ __('Généré par') }} {{ $entete['par'] }} · {{ $entete['le'] }}</p>
        </td>
    </tr></table></div>

    <h2>{{ __('Chiffres clés') }}</h2>
    @foreach (array_chunk($kpis, 3) as $rang)
        <table style="margin-bottom: 8px"><tr>
            @foreach ($rang as $i => [$libelle, $valeur, $couleur])
                <td class="carte" style="border-left: 4px solid {{ $couleur }}; width: 33%"><div class="l">{{ $libelle }}</div><div class="v" style="color: {{ $couleur }}">{{ $valeur }}</div></td>
                @if (! $loop->last)<td class="espace"></td>@endif
            @endforeach
        </tr></table>
    @endforeach

    @if ($graphes->isNotEmpty())
        <h2>{{ __('Comparaison') }}</h2>
        @foreach ($graphes->chunk(2) as $paire)
            <table style="margin-bottom: 8px"><tr>
                @foreach ($paire as $g)
                    @php
                        $donnees = collect($g['lignes']); $maxi = max(1, $donnees->max(fn ($l) => (float) $l[1])); $somme = max(1, $donnees->sum(fn ($l) => (float) $l[1]));
                        $jours = ($g['unite'] ?? '') === 'j';
                        $anneau = ($g['forme'] ?? 'barres') === 'anneau';
                    @endphp
                    <td class="graphe" style="width: 49%">
                        <h3>{{ $g['titre'] }}</h3>
                        @if ($anneau)
                            <table class="empile"><tr>
                                @foreach ($donnees as $l)<td style="width: {{ 100 * (float) $l[1] / $somme }}%; background: {{ $teintes[$loop->index % 8] }}"></td>@endforeach
                            </tr></table>
                            <table style="margin-top: 6px">
                                @foreach ($donnees as $l)
                                    <tr><td class="c"><span style="color: {{ $teintes[$loop->index % 8] }}">&#9632;</span> {{ \Illuminate\Support\Str::limit($l[0], 28) }}</td><td class="val">{{ $l[1] }} · {{ round(100 * (float) $l[1] / $somme) }} %</td></tr>
                                @endforeach
                            </table>
                        @else
                            <table>
                                @foreach ($donnees as $l)
                                    <tr>
                                        <td class="c" style="width: 34%">{{ \Illuminate\Support\Str::limit($l[0], 24) }}</td>
                                        <td><div class="piste"><div class="barre" style="width: {{ max(2, 100 * (float) $l[1] / $maxi) }}%; background: {{ $marine }}"></div></div></td>
                                        <td class="val" style="width: 14%">{{ $jours ? str_replace('.', ',', (string) $l[1]).' j' : $l[1] }}</td>
                                    </tr>
                                @endforeach
                            </table>
                            @if ($jours)<p class="note">{{ __('Moyenne de chaque service, en jours, sur ses courriers clôturés.') }}</p>@endif
                        @endif
                    </td>
                    @if ($paire->count() === 1)<td class="espace"></td><td style="width: 49%"></td>@elseif (! $loop->last)<td class="espace"></td>@endif
                @endforeach
            </tr></table>
        @endforeach
    @endif

    <h2 style="page-break-before: always">{{ __('Détail des chiffres') }}</h2>
    @foreach ($tableaux as $section)
        <div class="section">
            <h3 style="font-size: 9px; color: {{ $marine }}; margin: 12px 0 4px">{{ $section['titre'] }}</h3>
            @if ($section['lignes'] === [])
                <p class="note">{{ __('Aucune donnée.') }}</p>
            @else
                <table class="tableau">
                    <thead><tr>@foreach ($section['colonnes'] as $i => $col)<th class="{{ $i > 0 ? 'n' : '' }}">{{ $col }}</th>@endforeach</tr></thead>
                    <tbody>
                        @foreach ($section['lignes'] as $ligne)
                            <tr>@foreach ($ligne as $i => $cellule)<td class="{{ $i > 0 ? 'n' : '' }}">{{ $cellule ?? '—' }}</td>@endforeach</tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>
    @endforeach
</body>
</html>
