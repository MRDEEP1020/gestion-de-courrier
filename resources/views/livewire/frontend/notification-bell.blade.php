{{-- Affiche le centre de notifications, à la place de l'ancien texte fixe de la barre latérale. --}}
<div data-notifications-non-lues="{{ $this->nombreNonLues }}" data-sans-squelette>
<flux:dropdown position="bottom" align="end">
    {{-- Rapproche le badge du bouton, qui débordait trop. --}}
    <span class="relative inline-flex">
        <flux:button variant="ghost" icon="bell" size="sm" square :aria-label="__('Notifications')" />
        @if ($this->nombreNonLues > 0)
            <span class="badge-notif-pop pointer-events-none absolute -top-0.5 -end-0.5 flex h-4 min-w-4 items-center justify-center rounded-full bg-brand-danger px-1 text-[10px] font-semibold leading-none text-white ring-2 ring-white dark:ring-zinc-900">
                {{ $this->nombreNonLues > 9 ? '9+' : $this->nombreNonLues }}
            </span>
        @endif
    </span>

    <flux:menu class="w-80">
        <div class="flex items-center justify-between px-3 py-2">
            <flux:text class="font-medium text-brand-text-primary">{{ __('Notifications') }}</flux:text>
            @if ($this->nombreNonLues > 0)
                <button type="button" wire:click="marquerToutesCommeLues" class="text-xs text-brand-accent hover:underline">
                    {{ __('Tout marquer comme lu') }}
                </button>
            @endif
        </div>

        {{-- Utilise l'enveloppe commune à toutes les classes de notification. --}}
        @php
            $classesParCouleurCloche = [
                'danger' => 'bg-brand-danger',
                'warning' => 'bg-brand-warning',
                'success' => 'bg-brand-success',
                'navy' => 'bg-brand-navy',
                'blue' => 'bg-brand-accent',
                'neutre' => 'bg-brand-disabled-text',
            ];
        @endphp
        @forelse ($this->notifications as $notification)
            {{-- Rend la mise en évidence plus visible. --}}
            <flux:menu.item
                wire:click="marquerCommeLue('{{ $notification->id }}')"
                :href="$notification->data['lien']"
                wire:navigate
                @class([
                    'border-s-4',
                    '!border-brand-accent !bg-brand-accent-pale/40 dark:!bg-brand-accent/10' => ! $notification->read_at,
                    'border-transparent' => $notification->read_at,
                ])
            >
                <div class="flex min-w-0 items-center gap-2">
                    <div class="flex size-7 shrink-0 items-center justify-center rounded-full text-white {{ $classesParCouleurCloche[$notification->data['couleur'] ?? 'neutre'] ?? $classesParCouleurCloche['neutre'] }}">
                        <flux:icon :icon="$notification->data['icone'] ?? 'bell'" variant="micro" class="size-3.5" />
                    </div>
                    <div class="flex min-w-0 flex-col">
                        <span @class(['truncate text-sm', 'font-semibold' => ! $notification->read_at])>
                            {{ $notification->data['libelle'] }}
                        </span>
                        @if ($notification->data['sous_libelle'] ?? null)
                            <span class="truncate text-xs text-zinc-400">{{ $notification->data['sous_libelle'] }}</span>
                        @endif
                        {{-- Affiche le message de l'auteur. --}}
                        @if ($notification->data['commentaire'] ?? null)
                            <span class="truncate text-xs italic text-brand-text-primary">« {{ $notification->data['commentaire'] }} »</span>
                        @endif
                        <span class="text-xs text-zinc-400">{{ $notification->created_at->diffForHumans() }}</span>
                    </div>
                </div>
            </flux:menu.item>
        @empty
            <div class="flex flex-col items-center gap-2 px-3 py-6 text-center">
                <flux:icon.bell class="size-6 text-brand-text-muted" />
                <flux:text class="text-zinc-500">{{ __('Aucune notification pour l\'instant.') }}</flux:text>
            </div>
        @endforelse

        @if ($this->notifications->isNotEmpty())
            <flux:menu.separator />
            <flux:menu.item :href="route('notifications.index')" wire:navigate>
                {{ __('Voir toutes les notifications') }}
            </flux:menu.item>
        @endif
    </flux:menu>
</flux:dropdown>
</div>
