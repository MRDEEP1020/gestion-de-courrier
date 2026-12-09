<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>Bordereau {{ $courrier->numero_reference }}</title>
    <style>
@include('pdf.partials.police')
        body { font-family: 'Kumbh Sans', 'DejaVu Sans', sans-serif; font-size: 15px; color: #1a1a1a; }
        h1 { font-size: 24px; margin: 0 0 4px; }
        .reference { font-size: 18px; color: #444; margin: 0 0 24px; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 20px; }
        td { padding: 8px 4px; vertical-align: top; border-bottom: 1px solid #e0e0e0; }
        td.label { width: 35%; color: #666; text-transform: uppercase; font-size: 12.5px; }
        .footer { margin-top: 40px; font-size: 12.5px; color: #888; }
        .logo { height: 54px; margin-bottom: 18px; }
    </style>
</head>
<body>
    <img class="logo" src="{{ public_path('images/nsia-logo-clair.png') }}" alt="NSIA Assurances">
    {{-- Titre et pied modifiables dans Paramètres › Modèles de documents. --}}
    <h1>{{ \App\Models\Parametre::texteDocument('bordereau', 'titre') }}</h1>
    <p class="reference">Référence : <strong>{{ $courrier->numero_reference }}</strong></p>

    <table>
        <tr>
            <td class="label">Sens</td>
            <td>{{ $courrier->sens === 'entrant' ? 'Entrant' : 'Sortant' }}</td>
        </tr>
        <tr>
            <td class="label">Date de réception</td>
            <td>{{ $courrier->dateReceptionAffichee() }}</td>
        </tr>
        <tr>
            <td class="label">Objet</td>
            <td>{{ $courrier->objet }}</td>
        </tr>
        <tr>
            <td class="label">Type de document</td>
            <td>
                {{ $courrier->type_document }}
                @if ($courrier->sous_type_sinistre)
                    ({{ $courrier->sous_type_sinistre === 'materiel' ? 'Matériel' : 'Corporel' }})
                @endif
            </td>
        </tr>
        <tr>
            <td class="label">Mode de réception</td>
            <td>{{ $courrier->mode_reception }}</td>
        </tr>
        <tr>
            <td class="label">Service</td>
            {{-- Tolère l'absence de service d'un courrier entrant pas encore transféré. --}}
            <td>{{ $courrier->service?->nom ?? '-' }}</td>
        </tr>
        <tr>
            <td class="label">Expéditeur</td>
            <td>
                {{ $courrier->expediteur_nom ?: '-' }}
                @if ($courrier->expediteur_organisation)
                    ({{ $courrier->expediteur_organisation }})
                @endif
            </td>
        </tr>
        <tr>
            <td class="label">Destinataire(s)</td>
            <td>{{ $courrier->destinataire ?: '-' }}</td>
        </tr>
        <tr>
            <td class="label">Priorité</td>
            <td>{{ $courrier->priorite }}</td>
        </tr>
        <tr>
            <td class="label">Confidentialité</td>
            <td>Niveau {{ $courrier->confidentialite }}</td>
        </tr>
        <tr>
            <td class="label">Statut</td>
            <td>{{ \App\Models\Courrier::libelleStatut($courrier->statut) }}</td>
        </tr>
    </table>

    <p class="footer">{{ \App\Models\Parametre::texteDocument('bordereau', 'pied') }}</p>
</body>
</html>
