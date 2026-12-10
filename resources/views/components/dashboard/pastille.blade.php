{{-- Pastille colorée d'une carte de chiffre : le texte et l'icône portent le sens, jamais la couleur seule. --}}
@props(['ton' => 'neutre', 'icone' => null])

<span {{ $attributes->class(['inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 text-xs font-medium',
    match ($ton) {
        'succes' => 'bg-brand-success-light text-brand-success-dark',
        'danger' => 'bg-brand-danger-light text-brand-danger-dark',
        'attention' => 'bg-brand-warning-light text-brand-warning-dark',
        default => 'bg-zinc-100 text-zinc-700 dark:bg-white/5 dark:text-white/80',
    }]) }}>
    @if ($icone)<flux:icon :icon="$icone" variant="micro" class="size-3.5" />@endif
    {{ $slot }}
</span>
