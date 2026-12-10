<div class="w-full space-y-6 p-6">
    <div class="titre-avec-barre flex items-stretch gap-3">
        <span class="w-1 rounded-full" style="background: linear-gradient(180deg, #D4A72C, #15296B)"></span>
        <div>
            <flux:heading size="xl" level="1">{{ __('Décharges') }}</flux:heading>
            <p class="mt-1 text-sm text-zinc-600">{{ __('Signez la décharge des originaux papier reçus par votre entité et suivez les décharges signées.') }}</p>
        </div>
    </div>

    @php($aDecharger = $onglet === App\Livewire\Backend\Decharges::ONGLET_A_DECHARGER)

    {{-- Montre un onglet seulement à qui a le droit correspondant. --}}
    @if ($this->peutSigner && $this->peutSuivre)
        <div class="flex gap-5 border-b border-brand-border text-sm dark:border-zinc-700">
            <button type="button" wire:click="changerOnglet('{{ App\Livewire\Backend\Decharges::ONGLET_A_DECHARGER }}')" class="inline-flex items-center gap-2 border-b-2 pb-2 {{ $aDecharger ? 'border-brand-accent font-medium text-brand-accent' : 'border-transparent text-zinc-500 hover:text-zinc-700' }}">
                {{ __('À décharger') }}
                @if ($this->nombreADecharger > 0)
                    <flux:badge size="sm" color="amber">{{ $this->nombreADecharger }}</flux:badge>
                @endif
            </button>
            <button type="button" wire:click="changerOnglet('{{ App\Livewire\Backend\Decharges::ONGLET_SUIVI }}')" class="border-b-2 pb-2 {{ ! $aDecharger ? 'border-brand-accent font-medium text-brand-accent' : 'border-transparent text-zinc-500 hover:text-zinc-700' }}">
                {{ __('Suivi des décharges') }}
            </button>
        </div>
    @endif

    @if ($aDecharger && $this->peutSigner)
        <div class="grid gap-4 sm:grid-cols-2">
            <div class="rounded-2xl border border-brand-border bg-white p-5 shadow-sm dark:border-zinc-700 dark:bg-zinc-900">
                <p class="text-sm text-zinc-600">{{ __('En attente de décharge') }}</p>
                <p class="mt-1 text-2xl font-semibold">{{ $this->nombreADecharger }}</p>
                <p class="mt-1 text-xs text-zinc-500">{{ __('Courriers reçus à accepter ou à signer') }}</p>
            </div>
            <div class="rounded-2xl border border-brand-border bg-white p-5 shadow-sm dark:border-zinc-700 dark:bg-zinc-900">
                <p class="text-sm text-zinc-600">{{ __('Signées par moi') }}</p>
                <p class="mt-1 text-2xl font-semibold">{{ $this->nombreSigneesParMoi }}</p>
                <p class="mt-1 text-xs text-zinc-500">{{ __('Décharges que j\'ai signées moi-même') }}</p>
            </div>
        </div>
    @endif

    <div class="overflow-hidden rounded-2xl border border-brand-border bg-white shadow-sm dark:border-zinc-700 dark:bg-zinc-900">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-brand-border p-4 dark:border-zinc-700">
            <div>
                @if ($aDecharger)
                    <flux:heading level="2">{{ __('Courriers à décharger') }}</flux:heading>
                    <flux:text class="mt-1 text-sm text-zinc-500">{{ __('Courriers acceptés par votre entité dont l\'original papier attend une signature. Seule l\'enveloppe est visible : la première personne qui signe verrouille la décharge et accède au courrier.') }}</flux:text>
                @else
                    <flux:heading level="2">{{ __('Suivi des décharges') }}</flux:heading>
                    <flux:text class="mt-1 text-sm text-zinc-500">{{ __('Une décharge est signée par une personne de l\'entité destinataire à la réception de l\'original papier.') }}</flux:text>
                @endif
            </div>
        </div>

        <div class="grid gap-3 border-b border-brand-border bg-brand-surface-soft/60 p-4 sm:grid-cols-2 xl:grid-cols-6 dark:border-zinc-700">
            <flux:input type="search" wire:model.live.debounce.300ms="recherche" :label="__('Recherche')" :placeholder="$aDecharger ? __('N° courrier, objet ou expéditeur') : __('N° décharge, courrier ou objet')" class="xl:col-span-2" />
            <flux:select wire:model.live="serviceId" :label="__('Entité')">
                <flux:select.option value="">{{ __('Toutes les entités') }}</flux:select.option>
                @foreach ($services as $service)
                    <flux:select.option value="{{ $service->id }}">{{ $service->nom }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:select wire:model.live="filtre" :label="$aDecharger ? __('Statut') : __('Décharge')">
                {{-- Accepter et signer ne font qu'un seul geste : pas d'option séparée pour chaque étape. --}}
                <flux:select.option value="a_signer">{{ $aDecharger ? __('À accepter et signer') : __('À signer') }}</flux:select.option>
                @if ($aDecharger)
                    <flux:select.option value="signees_par_moi">{{ __('Signées par moi') }}</flux:select.option>
                    {{-- Réservé aux responsables : montre aussi ce que les autres ont signé. --}}
                    @if ($this->peutVoirTous)
                        <flux:select.option value="tous">{{ __('Tous') }}</flux:select.option>
                    @endif
                @else
                    <flux:select.option value="signees">{{ __('Signées') }}</flux:select.option>
                    <flux:select.option value="toutes">{{ __('Toutes') }}</flux:select.option>
                @endif
            </flux:select>
            <flux:input type="date" wire:model.live="dateDebut" :label="__('Acceptée à partir du')" />
            <flux:input type="date" wire:model.live="dateFin" :label="__('Acceptée jusqu’au')" />
            <div class="flex items-end sm:col-span-2 xl:col-span-6">
                <flux:button variant="subtle" icon="arrow-path" wire:click="reinitialiserFiltres">{{ __('Effacer les filtres') }}</flux:button>
            </div>
        </div>

        @if ($decharges->isEmpty())
            <div class="p-10 text-center">
                <flux:icon.document-check class="mx-auto size-9 text-zinc-400" />
                <flux:heading level="3" class="mt-3">{{ $filtre === 'a_signer' ? ($aDecharger ? __('Aucun courrier à décharger') : __('Aucune décharge en attente de signature')) : __('Aucun résultat pour ces filtres') }}</flux:heading>
                <flux:text class="mt-1 text-sm text-zinc-500">{{ __('Modifiez les critères de recherche ou effacez les filtres.') }}</flux:text>
            </div>
        @else
            @if ($aDecharger)
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="bg-brand-surface-soft text-xs uppercase text-zinc-500">
                        <tr>
                            <th class="px-4 py-3">{{ __('N° courrier') }}</th>
                            <th class="px-4 py-3">{{ __('Expéditeur / objet') }}</th>
                            <th class="px-4 py-3">{{ __('Type') }}</th>
                            <th class="px-4 py-3">{{ __('Reçu le') }}</th>
                            <th class="px-4 py-3">{{ __('Entité') }}</th>
                            <th class="px-4 py-3">{{ __('Statut') }}</th>
                            <th class="px-4 py-3 text-right">{{ __('Actions') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-brand-border dark:divide-zinc-700">
                        @foreach ($decharges as $decharge)
                            @php($courrier = $decharge->courrier)
                            <tr wire:key="courrier-a-decharger-{{ $decharge->id }}">
                                <td class="whitespace-nowrap px-4 py-3 font-semibold">{{ $courrier?->numero_reference }}</td>
                                <td class="max-w-xs px-4 py-3">
                                    {{-- Avant la signature, un pli confidentiel ne montre rien de son contenu. --}}
                                    @if (! $decharge->reception_signee_le && ($courrier?->confidentialite ?? 1) > 1)
                                        <div class="inline-flex items-center gap-1 text-zinc-500"><flux:icon.lock-closed class="size-4" /> {{ __('Pli confidentiel') }}</div>
                                    @else
                                        <div class="line-clamp-1 font-medium">{{ $courrier?->expediteur_organisation ?: ($courrier?->expediteur_nom ?: '-') }}</div>
                                        <div class="line-clamp-1 text-xs text-zinc-500">{{ $courrier?->objet }}</div>
                                    @endif
                                </td>
                                <td class="px-4 py-3">{{ $courrier?->type_document }}</td>
                                <td class="whitespace-nowrap px-4 py-3">{{ $courrier?->dateReceptionAffichee() }}</td>
                                <td class="px-4 py-3">{{ $decharge->service?->nom ?? '-' }}</td>
                                <td class="whitespace-nowrap px-4 py-3">
                                    @if ($decharge->reception_signee_le)
                                        <flux:badge color="green">{{ __('Signé par :nom', ['nom' => $decharge->receptionSigneePar?->name ?? '-']) }}</flux:badge>
                                        <div class="mt-1 text-xs text-zinc-500">{{ $decharge->reception_signee_le->format('d/m/Y H:i') }}</div>
                                    @elseif ($decharge->statut === App\Models\TransfertService::EN_ATTENTE)
                                        <flux:badge color="blue">{{ __('À accepter') }}</flux:badge>
                                    @else
                                        <flux:badge color="amber">{{ __('À signer') }}</flux:badge>
                                    @endif
                                </td>
                                <td class="whitespace-nowrap px-4 py-3 text-right">
                                    @if ($decharge->reception_signee_le)
                                        <flux:button size="sm" variant="primary" icon="arrow-right" :href="route('courriers.show', ['courrierId' => $decharge->courrier_id])" wire:navigate>{{ __('Ouvrir') }}</flux:button>
                                    @elseif ($decharge->statut === App\Models\TransfertService::EN_ATTENTE)
                                        @php($courrierAttente = App\Models\Courrier::with('dernierTransfert')->find($decharge->courrier_id))
                                        {{-- Un seul bouton pour toute personne de l'entité ; « Accepter » seul n'apparaît que pour un chef qui ne peut pas signer. --}}
                                        @if (auth()->user()->can('accepterDansLEntite', $courrierAttente))
                                            <flux:button size="sm" variant="primary" icon="pencil-square" wire:click="preparerAcceptation({{ $decharge->id }}, true)">{{ __('Accepter et signer') }}</flux:button>
                                        @elseif (auth()->user()->can('accepterTransfert', $courrierAttente))
                                            <flux:button size="sm" variant="primary" icon="check" wire:click="preparerAcceptation({{ $decharge->id }})">{{ __('Accepter') }}</flux:button>
                                        @else
                                            <span class="text-xs text-zinc-500">{{ __('En attente d\'acceptation') }}</span>
                                        @endif
                                    @elseif (auth()->user()->can('signerReceptionOriginal', App\Models\Courrier::find($decharge->courrier_id)))
                                        <flux:button size="sm" variant="primary" icon="pencil-square" wire:click="preparerSignature({{ $decharge->id }})">{{ __('Signer la décharge') }}</flux:button>
                                    @else
                                        <span class="text-xs text-zinc-500">{{ __('Pas à votre charge') }}</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @else
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="bg-brand-surface-soft text-xs uppercase text-zinc-500">
                        <tr>
                            <th class="px-4 py-3">{{ __('N° décharge / courrier') }}</th>
                            <th class="px-4 py-3">{{ __('Objet') }}</th>
                            <th class="px-4 py-3">{{ __('Entité destinataire') }}</th>
                            <th class="px-4 py-3">{{ __('Acceptée') }}</th>
                            <th class="px-4 py-3">{{ __('Décharge') }}</th>
                            <th class="px-4 py-3 text-right">{{ __('Actions') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-brand-border dark:divide-zinc-700">
                        @foreach ($decharges as $decharge)
                            @php($courrier = $decharge->courrier)
                            <tr wire:key="decharge-{{ $decharge->id }}">
                                <td class="whitespace-nowrap px-4 py-3">
                                    <div class="font-semibold">{{ $decharge->numero_decharge }}</div>
                                    <div class="text-xs text-zinc-500">{{ $courrier?->numero_reference }}</div>
                                </td>
                                <td class="max-w-xs px-4 py-3">
                                    <span class="line-clamp-2">{{ $courrier?->objet }}</span>
                                </td>
                                <td class="px-4 py-3">{{ $decharge->service?->nom ?? '-' }}</td>
                                <td class="whitespace-nowrap px-4 py-3">
                                    <div>{{ $decharge->decide_le?->format('d/m/Y H:i') ?? '-' }}</div>
                                    @if ($decharge->decidePar)
                                        <div class="text-xs text-zinc-500">{{ __('par :nom', ['nom' => $decharge->decidePar->name]) }}</div>
                                    @endif
                                </td>
                                <td class="whitespace-nowrap px-4 py-3">
                                    @if ($decharge->reception_signee_le)
                                        <flux:badge color="green">{{ __('Signée') }}</flux:badge>
                                        <div class="mt-1 text-xs text-zinc-500">{{ __(':nom le :date', ['nom' => $decharge->receptionSigneePar?->name ?? '-', 'date' => $decharge->reception_signee_le->format('d/m/Y H:i')]) }}</div>
                                    @else
                                        <flux:badge color="amber">{{ __('À signer') }}</flux:badge>
                                    @endif
                                </td>
                                <td class="whitespace-nowrap px-4 py-3 text-right">
                                    <div class="inline-flex items-center gap-2">
                                        @if ($this->peutVoirDecharge)
                                            {{-- Montre la décharge dans GEC une fois signée ; l'impression reste possible avant. --}}
                                            @if ($decharge->reception_signee_le)
                                                <x-decharge.voir :transfert="$decharge" />
                                            @endif
                                            <flux:button size="sm" variant="ghost" icon="printer" :href="route('transferts.decharge', $decharge)" target="_blank" :aria-label="__('Imprimer la décharge')" :title="__('Imprimer la décharge')" />
                                        @endif
                                        @if ($decharge->reception_signee_le && ! $decharge->original_remis_le && auth()->user()->can('marquerOriginalRemis', App\Models\Courrier::find($decharge->courrier_id)))
                                            {{-- Garde la confirmation de remise pour les décharges signées avant la décharge de groupe. --}}
                                            <flux:button size="sm" variant="primary" icon="check" :href="route('courriers.show', ['courrierId' => $decharge->courrier_id, 'onglet' => 'circuit'])" wire:navigate>
                                                {{ __('Confirmer la remise') }}
                                            </flux:button>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @endif
            <div class="border-t border-brand-border p-4 dark:border-zinc-700">{{ $decharges->links() }}</div>
        @endif
    </div>

    {{-- Reprend la fenêtre d'acceptation de la fiche du courrier, avec l'enveloppe seulement. --}}
    @if (($transfert = $this->transfertEnAcceptation) && $transfert->courrier)
        <x-circuit.modale nom="accepter-courrier" icone="check" ton="succes" :titre="$signerAussi ? __('Accepter ce courrier et signer sa décharge ?') : __('Accepter ce courrier ?')" :courrier="$transfert->courrier" action="accepter" :libelle="$signerAussi ? __('Accepter et signer') : __('Accepter le courrier')"
            :rappel="$transfert->courrier->confidentialite > 1 ? '' : null"
            :etapes="[
                __('Une décharge numérotée est créée pour la remise de l\'original.'),
                __('Le contenu du courrier devient visible pour votre service.'),
                __('L\'accueil est prévenu pour remettre l\'original papier à votre entité.'),
                __('La personne de l\'entité qui reçoit l\'original signe la décharge ; vous pouvez ensuite affecter le courrier.'),
            ]">
            <flux:text>{{ __('Transféré par :agent le :date.', ['agent' => $transfert->transferePar?->name ?? __('L\'accueil'), 'date' => $transfert->created_at?->format('d/m/Y H:i')]) }}</flux:text>
            @if ($signerAussi)
                <flux:text>{{ __('Confirmez que vous avez bien reçu l\'original papier : votre nom figure comme signature dans le cadre « Reçu par » de la décharge.') }}</flux:text>
                <x-circuit.apercu-signature :nom="auth()->user()->name" />
            @endif
        </x-circuit.modale>
    @endif

    {{-- Reprend la fenêtre de signature de la fiche du courrier, avec l'enveloppe seulement. --}}
    @if (($transfert = $this->transfertEnSignature) && $transfert->courrier)
        <x-circuit.modale nom="signer-decharge" icone="pencil-square" ton="succes" :titre="__('Signer la décharge')" :courrier="$transfert->courrier" action="signer" :libelle="__('Signer la décharge')"
            :rappel="$transfert->courrier->confidentialite > 1 ? '' : null"
            :etapes="[
                __('Votre nom figure comme signature dans le cadre « Reçu par » de la décharge, avec la date et l\'heure.'),
                __('La première signature verrouille la décharge : personne d\'autre de l\'entité ne peut plus la signer.'),
                __('Vous accédez au courrier, et le chef de l\'entité est prévenu pour l\'affecter.'),
            ]">
            <div class="rounded-xl bg-brand-surface-soft p-3 dark:bg-zinc-800">
                <div class="min-w-0">
                    <div class="text-xs text-zinc-500">{{ __('Entité destinataire') }}</div>
                    <div class="truncate font-semibold">{{ $transfert->service?->nom ?? '-' }}</div>
                </div>
            </div>
            <flux:text>{{ __('Confirmez que vous avez bien reçu l\'original papier de ce courrier.') }}</flux:text>
            <x-circuit.apercu-signature :nom="auth()->user()->name" />
        </x-circuit.modale>
    @endif
</div>
