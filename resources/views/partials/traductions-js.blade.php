{{-- Donne au JavaScript les messages qu'il affiche, dans la langue en cours. Bloc de données, jamais exécuté. --}}
@php
    $traductionsJs = collect([
        'Conteneur d’aperçu introuvable dans la page.',
        'Accès refusé à ce document.',
        'Document introuvable sur le stockage - signalez-le à un administrateur.',
        'Réponse HTTP :code en récupérant l’aperçu.',
        'Page indisponible - réessayez dans un instant.',
        'Réessayer',
        'Session expirée : rechargez la page puis réessayez.',
        'Le serveur a refusé l\'abonnement de ce navigateur.',
        'Vous n\'êtes plus connecté : reconnectez-vous.',
        'Erreur du serveur (HTTP :code).',
    ])->mapWithKeys(fn (string $texte) => [$texte => __($texte)]);
@endphp
<script type="application/json" id="gec-traductions">{!! json_encode($traductionsJs, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) !!}</script>
