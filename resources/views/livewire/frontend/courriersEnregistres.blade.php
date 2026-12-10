<section class="w-full">
    <x-page-titre :titre="__('Courriers enregistrés')" :fil="['Courriers' => null]" />

    <div class="flex items-center gap-3">
        <div>
            <flux:subheading>{{ __('Les courriers entrants déjà enregistrés dans le système, par étape du transfert vers leur service.') }}</flux:subheading>
        </div>
    </div>

    <div class="onglets-modele mt-6 ">
        <flux:button size="sm" :variant="$onglet === 'en_attente_de_transfert' ? 'primary' : 'ghost'" :aria-pressed="$onglet === 'en_attente_de_transfert' ? 'true' : 'false'" wire:click="changerOnglet('en_attente_de_transfert')">
            {{ __('En attente de transfert') }}
        </flux:button>
        <flux:button size="sm" :variant="$onglet === 'en_cours_de_transfert' ? 'primary' : 'ghost'" :aria-pressed="$onglet === 'en_cours_de_transfert' ? 'true' : 'false'" wire:click="changerOnglet('en_cours_de_transfert')">
            {{ __('En attente d\'acceptation') }}
        </flux:button>
        <flux:button size="sm" :variant="$onglet === 'enregistre' ? 'primary' : 'ghost'" :aria-pressed="$onglet === 'enregistre' ? 'true' : 'false'" wire:click="changerOnglet('enregistre')">
            {{ __('Acceptés') }}
        </flux:button>
        {{-- Permet de suivre en lecture seule les courriers transférés à toutes leurs étapes. --}}
        <flux:button size="sm" icon="eye" :variant="$onglet === 'suivi' ? 'primary' : 'ghost'" :aria-pressed="$onglet === 'suivi' ? 'true' : 'false'" wire:click="changerOnglet('suivi')">
            {{ __('Suivi') }}
        </flux:button>
    </div>

    
    @if ($this->courriers->isEmpty())
        <flux:text class="mt-6 text-zinc-500">
            @if ($onglet === 'en_attente_de_transfert')
                {{ __('Aucun courrier en attente de transfert.') }}
            @elseif ($onglet === 'en_cours_de_transfert')
                {{ __('Aucun courrier en attente d\'acceptation.') }}
            @elseif ($onglet === 'suivi')
                {{ __('Aucun courrier à suivre pour l\'instant.') }}
            @else
                {{ __('Aucun courrier accepté en attente d\'affectation.') }}
            @endif
        </flux:text>
    @else
        <flux:heading level="2" class="mt-4 rounded-t-2xl border border-b-0 border-brand-border bg-white px-5 py-4 dark:border-zinc-800 dark:bg-zinc-900">{{ __('Liste des courriers') }} ({{ $this->courriers->total() }})</flux:heading>

        {{-- Met le tableau au même format que « Tous les courriers ». --}}
        <div class="@container overflow-x-auto rounded-b-2xl border border-brand-border bg-white dark:border-zinc-800 dark:bg-zinc-900">
            <table class="w-full text-sm">
                <thead class="border-b border-brand-border bg-brand-surface-soft text-left text-xs font-semibold uppercase tracking-wide text-zinc-500 dark:border-zinc-400 dark:text-zinc-400">
                    <tr>
                        <th class="w-px whitespace-nowrap py-3 pr-3 @min-[60rem]:pr-5 pl-4">{{ __('Référence') }}</th>
                        <th class="py-3 pr-3 @min-[60rem]:pr-5">{{ __('Objet') }}</th>
                        <th class="py-3 pr-3 @min-[60rem]:pr-5">{{ __('Type') }}</th>
                        <th class="py-3 pr-3 @min-[60rem]:pr-5">{{ __('Service') }}</th>
                        @if ($onglet === 'suivi')
                            <th class="w-px py-3 pr-3 @min-[60rem]:pr-5">{{ __('Statut') }}</th>
                            <th class="py-3 pr-3 @min-[60rem]:pr-5">{{ __('Affecté à') }}</th>
                            <th class="w-px whitespace-nowrap py-3 pr-4">{{ __('Dernier mouvement') }}</th>
                        @else
                            <th class="w-px whitespace-nowrap py-3 pr-4">{{ __('Date de réception') }}</th>
                        @endif
                    </tr>
                </thead>
                <tbody class="divide-y divide-zinc-200 dark:divide-zinc-700">
                    @foreach ($this->courriers as $courrier)
                        @php
                            $suivi = $onglet === 'suivi';
                            $serviceLigne = $courrier->service?->nom ?? __('-');
                            $affecteLigne = $courrier->affectationCourante?->collaborateur?->name ?? __('-');
                        @endphp
                        <tr class="cursor-pointer hover:bg-zinc-50 dark:hover:bg-zinc-800" x-on:click="window.location = '{{ route('courriers.show', $courrier->id) }}'">
                            <td class="whitespace-nowrap py-4 pr-3 @min-[60rem]:pr-5 pl-4 font-medium">
                                <span class="block max-w-36 truncate" title="{{ $courrier->numero_reference }}"><flux:link :href="route('courriers.show', $courrier->id)" wire:navigate class="text-brand-accent">{{ $courrier->numero_reference }}</flux:link></span>
                            </td>
                            <td class="{{ $suivi ? 'w-[40%]' : 'w-[56%]' }} min-w-32 py-4 pr-3 @min-[60rem]:pr-5">
                                <div class="w-0 min-w-full truncate" title="{{ $courrier->objet }}">{{ $courrier->objet }}</div>
                            </td>
                            <td class="{{ $suivi ? 'w-[14%]' : 'w-[18%]' }} min-w-20 py-4 pr-3 @min-[60rem]:pr-5 text-zinc-500">
                                <div class="w-0 min-w-full truncate" title="{{ $courrier->type_document }}">{{ $courrier->type_document }}</div>
                            </td>
                            {{-- Tolère l'absence de service d'un courrier à transférer. --}}
                            <td class="{{ $suivi ? 'w-[22%]' : 'w-[26%]' }} min-w-20 py-4 pr-3 @min-[60rem]:pr-5 text-zinc-500">
                                <div class="w-0 min-w-full truncate" title="{{ $serviceLigne }}">{{ $serviceLigne }}</div>
                            </td>
                            @if ($suivi)
                                <td class="whitespace-nowrap py-4 pr-3 @min-[60rem]:pr-5">
                                    <x-statut-badge :statut="$courrier->statut" class="rounded-md! px-2! font-semibold!" />
                                </td>
                                <td class="w-[24%] min-w-20 py-4 pr-3 @min-[60rem]:pr-5 text-zinc-500">
                                    <div class="w-0 min-w-full truncate" title="{{ $affecteLigne }}">{{ $affecteLigne }}</div>
                                </td>
                                <td class="whitespace-nowrap py-4 pr-4 text-zinc-500">{{ $courrier->updated_at->format('d/m/Y H:i') }}</td>
                            @else
                                <td class="whitespace-nowrap py-4 pr-4 text-zinc-500">{{ $courrier->date_mouvement->format('d/m/Y') }}</td>
                            @endif
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="mt-4">
            {{ $this->courriers->links() }}
        </div>
    @endif
</section>
