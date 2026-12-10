{{-- Haut de page du modèle TailAdmin : grand titre à gauche, fil d'Ariane à droite. --}}
{{-- $fil : ['Libellé' => adresse ou null], sans l'accueil ni la page courante ; les boutons de la page vont dans le contenu. --}}
@props(['titre', 'fil' => []])

<div {{ $attributes->class('flex flex-wrap items-center justify-between gap-3') }}>
    <flux:heading level="1">{{ $titre }}</flux:heading>

    <div class="flex flex-wrap items-center gap-3">
        <nav aria-label="{{ __('Fil d\'Ariane') }}">
            <ol class="flex items-center gap-1.5 text-sm text-zinc-500 dark:text-zinc-400">
                @foreach (['Accueil' => route('home')] + $fil as $libelle => $adresse)
                    <li class="flex items-center gap-1.5">
                        @if ($adresse)
                            <a href="{{ $adresse }}" wire:navigate class="hover:text-brand-accent">{{ __($libelle) }}</a>
                        @else
                            <span>{{ __($libelle) }}</span>
                        @endif
                        <flux:icon.chevron-right variant="micro" class="size-4" />
                    </li>
                @endforeach
                <li class="text-zinc-800 dark:text-white/90" aria-current="page">{{ $titre }}</li>
            </ol>
        </nav>
        {{ $slot }}
    </div>
</div>
