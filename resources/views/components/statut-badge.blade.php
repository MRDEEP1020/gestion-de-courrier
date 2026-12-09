@props(['statut'])

{{-- Affiche le badge de statut d'un courrier, avec la correspondance statut et couleur à un seul endroit. --}}
@php
    $classes = match ($statut) {
        'traite' => 'bg-brand-success-light text-brand-success-dark',
        // Violet, propre à « Affecté » (2026-12-04) : en vert comme « Traité », un courrier encore à traiter semblait terminé.
        'affecte' => 'bg-violet-100 text-violet-700 dark:bg-violet-500/20 dark:text-violet-300',
        'archive' => 'bg-brand-disabled-bg text-brand-disabled-text',
        'rejete' => 'bg-brand-danger-light text-brand-danger-dark',
        'en_traitement', 'enregistre' => 'bg-brand-info-light text-brand-info-dark',
        'en_attente_information', 'en_attente_de_transfert', 'en_validation', 'en_cours_de_transfert', 'en_attente_signature_dg', 'en_attente_tresorerie' => 'bg-brand-warning-light text-brand-warning-dark',
        default => 'bg-brand-disabled-bg text-brand-disabled-text',
    };
@endphp
<span {{ $attributes->class(['inline-flex items-center rounded-full px-3 py-0.5 text-xs font-medium', $classes]) }}>
    {{ \App\Models\Courrier::libelleStatut($statut) }}
</span>
