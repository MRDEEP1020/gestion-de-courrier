{{-- Met en page la décharge de remise de l'original papier comme une décharge classique. --}}
@php
    $modele ??= \App\Models\Parametre::actuel()->modeleDecharge();
    $remisPar = $transfert->originalRemisPar ?? $transfert->transferePar;
    // Donne la personne de l'entité qui a signé à la réception (décharge de groupe) ; en pointillés tant que personne n'a signé.
    $recuPar = $transfert->receptionSigneePar;
    // Donne le titre du chef quand c'est lui qui signe ; quelqu'un d'autre de l'entité signe « pour le compte de » l'entité.
    $titreChef ??= $recuPar !== null && $recuPar->id === $transfert->service?->responsable_id
        ? ($transfert->service?->titreChef() ?? 'Responsable')
        : 'pour le compte de';
    $dateDocument = ($transfert->original_remis_le ?? $transfert->decide_le ?? now())->locale('fr');
    $expediteur = $courrier->expediteur_organisation ?: $courrier->expediteur_nom;
    $reperes = [
        '{recu_par}' => $recuPar?->name ?? '…………………………………………',
        '{titre_chef}' => $titreChef,
        '{service}' => $transfert->service?->nom ?? '…………………………',
        '{remis_par}' => $remisPar?->name ?? '…………………………………………',
        '{date_acceptation}' => $transfert->decide_le?->format('d/m/Y à H:i') ?? '…………………',
        '{reference}' => $courrier->numero_reference,
    ];
    // Échappe le texte de l'administrateur puis remplace les repères par des valeurs échappées, en gras sauf le titre.
    $remplir = function (string $texte, bool $gras = false) use ($reperes) {
        $html = nl2br(e($texte), false);
        foreach ($reperes as $repere => $valeur) {
            $html = str_replace($repere, $gras && $repere !== '{titre_chef}' ? '<strong>'.e($valeur).'</strong>' : e($valeur), $html);
        }

        return new \Illuminate\Support\HtmlString($html);
    };
@endphp
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>Décharge {{ $transfert->numero_decharge }}</title>
    <style>
@include('pdf.partials.police')
        @page { margin: 0; }
        body { font-family: 'Kumbh Sans', 'DejaVu Sans', sans-serif; font-size: 12.5px; color: #1d2433; line-height: 1.45; margin: 0; }
        table { width: 100%; border-collapse: collapse; }
        td { vertical-align: top; padding: 0; }
        .bandeau { height: 9px; background: #15296B; }
        .bandeau-or { height: 3px; background: #D4A72C; }
        .page { padding: 20px 48px 0; }
        .logo img { height: 48px; }
        .societe { font-size: 10.5px; color: #6b7385; margin-top: 5px; line-height: 1.35; }
        .meta { text-align: right; }
        .numero { font-size: 15px; font-weight: bold; color: #15296B; }
        .date { font-size: 11.5px; color: #6b7385; margin-top: 3px; }
        .titre { margin-top: 14px; }
        h1 { font-size: 27px; letter-spacing: 4px; color: #15296B; margin: 0; line-height: 1.1; }
        .sous-titre { font-size: 11px; letter-spacing: 2px; color: #8a6d12; margin: 5px 0 0; }
        .reperes { margin-top: 12px; background: #15296B; }
        .reperes td { width: 33.33%; padding: 8px 16px; color: #ffffff; }
        .reperes .etiquette { font-size: 9px; letter-spacing: 1.5px; text-transform: uppercase; color: #D4A72C; }
        .reperes .valeur { font-size: 14px; font-weight: bold; margin-top: 2px; }
        .corps { margin: 12px 0 0; padding: 9px 18px; background: #f5f6fa; border-left: 4px solid #D4A72C; font-size: 13px; line-height: 1.5; text-align: justify; }
        .corps strong { color: #0b1640; }
        .section { font-size: 10px; font-weight: bold; letter-spacing: 2px; text-transform: uppercase; color: #15296B; margin: 18px 0 3px; padding-bottom: 4px; border-bottom: 1.5px solid #15296B; }
        .details td { padding: 3px 0; border-bottom: 1px solid #e4e7ef; }
        .details td.libelle { width: 28%; color: #6b7385; }
        .parcours td { padding: 3px 0; border-bottom: 1px solid #e4e7ef; font-size: 12px; }
        .parcours td.etape { width: 22px; font-weight: bold; color: #D4A72C; }
        .parcours td.libelle { width: 25%; color: #6b7385; }
        .signatures { margin-top: 18px; }
        .signatures td.remis { width: 42%; }
        .signatures td.espace { width: 4%; }
        .signatures td.recu { width: 54%; }
        .bloc { border: 1px solid #d5d9e6; border-top: 3px solid #15296B; padding: 10px 14px; height: 128px; }
        .recu .bloc { border-top-color: #D4A72C; }
        .bloc .entete-bloc { font-size: 9.5px; font-weight: bold; letter-spacing: 1.5px; text-transform: uppercase; color: #15296B; margin-bottom: 6px; }
        .bloc .nom { font-size: 13px; font-weight: bold; }
        .bloc .quand { font-size: 11px; color: #6b7385; margin-top: 2px; }
        .bloc .note { font-size: 10.5px; color: #6b7385; margin-top: 24px; border-top: 1px solid #e4e7ef; padding-top: 6px; }
        .zone-signature { margin-top: 2px; height: 52px; font-size: 10.5px; color: #9aa1b2; }
        .signature { font-family: DejaVu Serif, serif; font-style: italic; font-size: 18px; color: #15296B; text-align: center; border-bottom: 1px solid #15296B; padding-bottom: 0; line-height: 1.25; }
        .signature-mention { font-size: 9.5px; color: #2f7d4f; text-align: center; margin-top: 2px; }
        .observations { height: 21px; border-bottom: 1px dotted #a7aec0; }
        .mention { margin: 18px 0 0; font-size: 11.5px; font-style: italic; text-align: center; color: #4a5266; }
        .pied { position: fixed; bottom: 0; left: 0; right: 0; background: #f5f6fa; border-top: 2px solid #D4A72C; padding: 9px 48px; font-size: 9.5px; color: #6b7385; text-align: center; }
    </style>
</head>
<body>
    <div class="bandeau"></div>
    <div class="bandeau-or"></div>

    <div class="pied">
        Décharge {{ $transfert->numero_decharge }} - courrier {{ $courrier->numero_reference }} - générée par GEC le {{ now()->format('d/m/Y à H:i') }}.
        {{ $remplir($modele['pied']) }}
    </div>

    <div class="page">
        <table>
            <tr>
                <td class="logo">
                    <img src="{{ public_path('images/nsia-logo-clair.png') }}" alt="NSIA Assurances">
                    @if (filled($modele['societe']))
                        <div class="societe">{{ $remplir($modele['societe']) }}</div>
                    @endif
                </td>
                <td class="meta">
                    <div class="numero">DÉCHARGE N° {{ $transfert->numero_decharge }}</div>
                    <div class="date">{{ $modele['ville'] }}, le {{ $dateDocument->translatedFormat('j F Y') }} à {{ $dateDocument->format('H:i') }}</div>
                </td>
            </tr>
        </table>

        <div class="titre">
            <h1>{{ $modele['titre'] }}</h1>
            @if (filled($modele['sous_titre']))
                <p class="sous-titre">{{ $modele['sous_titre'] }}</p>
            @endif
        </div>

        <table class="reperes">
            <tr>
                <td>
                    <div class="etiquette">N° de référence</div>
                    <div class="valeur">{{ $courrier->numero_reference }}</div>
                </td>
                <td>
                    <div class="etiquette">Reçu le</div>
                    <div class="valeur">{{ $courrier->dateReceptionAffichee() }}</div>
                </td>
                <td>
                    <div class="etiquette">Type de document</div>
                    <div class="valeur">{{ $courrier->type_document ?: '-' }}</div>
                </td>
            </tr>
        </table>

        <p class="corps">{{ $remplir($modele['formule'], gras: true) }}</p>

        <div class="section">Le courrier remis</div>
        <table class="details">
            <tr>
                <td class="libelle">Expéditeur</td>
                <td><strong>{{ $expediteur ?: '-' }}</strong></td>
            </tr>
            <tr>
                <td class="libelle">Objet</td>
                <td>{{ $courrier->objet ?: '-' }}</td>
            </tr>
            <tr>
                <td class="libelle">Pièce(s) jointe(s)</td>
                <td>
                    @forelse ($courrier->piecesJointes as $pieceJointe)
                        {{ $pieceJointe->nom_original }}@if (! $loop->last)<br>@endif
                    @empty
                        Aucune
                    @endforelse
                </td>
            </tr>
        </table>

        <div class="section">Parcours dans GEC</div>
        <table class="parcours">
            <tr>
                <td class="etape">1</td>
                <td class="libelle">Transféré par</td>
                <td>{{ $transfert->transferePar?->name ?? '-' }} - le {{ $transfert->created_at?->format('d/m/Y à H:i') }}</td>
            </tr>
            <tr>
                <td class="etape">2</td>
                <td class="libelle">Accepté par</td>
                <td>{{ $transfert->decidePar?->name ?? '-' }} ({{ $transfert->service?->nom }}) - le {{ $transfert->decide_le?->format('d/m/Y à H:i') }}</td>
            </tr>
            <tr>
                <td class="etape">3</td>
                <td class="libelle">Remise de l'original</td>
                <td>
                    @if ($transfert->original_remis_le && $transfert->originalRemisPar)
                        Confirmée par {{ $transfert->originalRemisPar->name }} le {{ $transfert->original_remis_le->format('d/m/Y à H:i') }}
                    @elseif ($transfert->original_remis_le)
                        Remis contre signature de la décharge le {{ $transfert->original_remis_le->format('d/m/Y à H:i') }}
                    @else
                        Pas encore confirmée dans GEC
                    @endif
                </td>
            </tr>
            <tr>
                <td class="etape">4</td>
                <td class="libelle">Réception de l'original</td>
                <td>
                    @if ($transfert->reception_signee_le)
                        Signée électroniquement par {{ $transfert->receptionSigneePar?->name }} le {{ $transfert->reception_signee_le->format('d/m/Y à H:i') }}
                    @else
                        Pas encore signée dans GEC
                    @endif
                </td>
            </tr>
        </table>

        {{-- Montre la signature de réception faite dans l'application, avec la date et l'heure. --}}
        <table class="signatures">
            <tr>
                <td class="remis">
                    <div class="bloc">
                        <div class="entete-bloc">{{ $remplir($modele['cadre_remis']) }}</div>
                        <div class="nom">{{ $remisPar?->name }}</div>
                        <div class="quand">Le {{ $transfert->original_remis_le?->format('d/m/Y') ?? '……… / ……… / …………' }} à {{ $transfert->original_remis_le?->format('H:i') ?? '……… h ………' }}</div>
                        <div class="note">{{ $transfert->originalRemisPar ? 'Remise confirmée dans GEC - sans signature' : 'Remis contre la signature ci-contre' }}</div>
                    </div>
                </td>
                <td class="espace"></td>
                <td class="recu">
                    <div class="bloc">
                        <div class="entete-bloc">{{ $remplir($modele['cadre_recu']) }}</div>
                        <div class="nom">{{ $recuPar?->name }}</div>
                        <div class="quand">Le {{ $transfert->reception_signee_le?->format('d/m/Y') ?? '……… / ……… / …………' }} à {{ $transfert->reception_signee_le?->format('H:i') ?? '……… h ………' }}</div>
                        <div class="zone-signature">
                            @if ($transfert->reception_signee_le)
                                <div class="signature">{{ $recuPar?->name }}</div>
                                <div class="signature-mention">Signé électroniquement dans GEC le {{ $transfert->reception_signee_le->format('d/m/Y à H:i') }}</div>
                            @else
                                Signature et cachet du service
                            @endif
                        </div>
                    </div>
                </td>
            </tr>
        </table>

        @if (filled($modele['observations']))
            <div class="section">{{ $modele['observations'] }}</div>
            <div class="observations"></div>
            <div class="observations"></div>
        @endif

        @if (filled($modele['mention']))
            <p class="mention">{{ $remplir($modele['mention']) }}</p>
        @endif
    </div>
</body>
</html>
