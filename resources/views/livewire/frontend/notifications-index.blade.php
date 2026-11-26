{{-- Affiche la page complète des notifications. --}}
<section class="w-full">
    <flux:breadcrumbs>
        <flux:breadcrumbs.item href="{{ route('dashboard') }}" wire:navigate>{{ __('Accueil') }}</flux:breadcrumbs.item>
        <flux:breadcrumbs.item>{{ __('Notifications') }}</flux:breadcrumbs.item>
    </flux:breadcrumbs>

    <div class="mt-3 flex flex-wrap items-center justify-between gap-4">
        <flux:heading level="1">{{ __('Notifications') }}</flux:heading>

        @if ($notifications->contains(fn ($n) => $n->read_at === null))
            <flux:button size="sm" variant="outline" wire:click="marquerToutesCommeLues">
                {{ __('Tout marquer comme lu') }}
            </flux:button>
        @endif
    </div>

    {{-- Donne un meilleur aspect à la ligne, la lecture ne faisant qu'assombrir l'ancienne. --}}
    {{-- Utilise l'enveloppe commune à toutes les classes de notification. --}}
    @php
        $classesParCouleur = [
            'danger' => 'bg-brand-danger',
            'warning' => 'bg-brand-warning',
            'success' => 'bg-brand-success',
            'navy' => 'bg-brand-navy',
            'blue' => 'bg-brand-accent',
            'neutre' => 'bg-brand-disabled-text',
        ];
    @endphp
    <div class="mt-6 divide-y divide-brand-border overflow-hidden rounded-2xl border border-brand-border bg-white shadow-sm dark:divide-zinc-700 dark:border-zinc-700 dark:bg-zinc-900">
        @forelse ($notifications as $notification)
            <a
                href="{{ $notification->data['lien'] }}"
                wire:navigate
                wire:click="marquerCommeLue('{{ $notification->id }}')"
                @class([
                    'flex items-center gap-4 border-s-4 p-4 transition-colors hover:bg-zinc-50 dark:hover:bg-zinc-800',
                    'border-brand-accent bg-brand-accent-pale/40 dark:bg-brand-accent/10' => ! $notification->read_at,
                    'border-transparent' => $notification->read_at,
                ])
            >
                <div class="flex size-10 shrink-0 items-center justify-center rounded-full text-white {{ $classesParCouleur[$notification->data['couleur'] ?? 'neutre'] ?? $classesParCouleur['neutre'] }}">
                    <flux:icon :icon="$notification->data['icone'] ?? 'bell'" class="size-5" />
                </div>
                <div class="min-w-0 flex-1">
                    <flux:text @class(['font-semibold text-brand-text-primary' => ! $notification->read_at, 'font-medium text-brand-text-primary' => $notification->read_at])>
                        {{ $notification->data['libelle'] }}
                    </flux:text>
                    @if ($notification->data['sous_libelle'] ?? null)
                        <flux:text class="block truncate text-sm text-zinc-500">{{ $notification->data['sous_libelle'] }}</flux:text>
                    @endif
                    {{-- Affiche le message de l'auteur. --}}
                    @if ($notification->data['commentaire'] ?? null)
                        <flux:text class="mt-1 block rounded-md border-s-2 border-brand-accent bg-brand-surface-soft px-2 py-1 text-sm text-brand-text-primary dark:bg-zinc-800">
                            « {{ $notification->data['commentaire'] }} »
                        </flux:text>
                    @endif
                    {{-- Montre qui a envoyé chaque notification. --}}
                    @if ($notification->data['envoye_par'] ?? null)
                        <flux:text class="mt-0.5 block text-xs text-zinc-400">
                            {{ __('Envoyé par :nom', ['nom' => $notification->data['envoye_par']]) }}
                        </flux:text>
                    @endif
                </div>
                <flux:text class="shrink-0 text-xs text-zinc-400">{{ $notification->created_at->diffForHumans() }}</flux:text>
            </a>
        @empty
            <div class="flex flex-col items-center justify-center gap-2 p-10 text-center">
                <div class="flex size-14 items-center justify-center rounded-full bg-brand-surface-soft">
                    <flux:icon.bell class="size-6 text-brand-text-muted" />
                </div>
                <flux:text class="text-zinc-500">{{ __('Aucune notification pour l\'instant.') }}</flux:text>
            </div>
        @endforelse
    </div>

    <div class="mt-4">{{ $notifications->links() }}</div>
</section>
