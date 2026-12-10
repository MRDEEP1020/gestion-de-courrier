{{-- Tableau de bord dans la disposition du modèle TailAdmin : chiffres et graphique à gauche, --}}
{{-- jauge, tâches et notifications à droite, derniers courriers sur toute la largeur. Chaque bloc a son privilège. --}}
<section class="w-full space-y-4 md:space-y-6">
    <x-page-titre :titre="__('Tableau de bord')" />

    @php
        $cartesKpi = collect([
            $this->mesCourriersATransferer, $this->mesCourriersEnAttenteAcceptation, $this->mesCourriersAcceptes,
            $this->courrierEntrantAujourdhui, $this->courrierSortantAujourdhui, $this->enAttenteDeTraitement,
            $this->courriersUrgents, $this->courriersEnRetard, $this->courriersAAffecter,
        ])->whereNotNull();
        // Ne met un lien sur la carte que si la page est accessible, pour éviter un 403.
        $lienMesCourriers = auth()->user()->can('voirMesCourriers', App\Models\Courrier::class);
    @endphp

    <div class="grid grid-cols-12 items-start gap-4 md:gap-6">
        <div class="col-span-12 space-y-4 md:space-y-6 xl:col-span-7">
            @if ($cartesKpi->isNotEmpty())
                <div x-data="squeletteMinimum()">
                    <div wire:loading.class.remove="hidden" x-ref="sentinelle" class="hidden" aria-hidden="true"></div>
                    <div x-show="visible" x-cloak class="grid gap-4 sm:grid-cols-2 md:gap-5 lg:grid-cols-3">
                        @for ($i = 0; $i < $cartesKpi->count(); $i++)
                            <x-skeleton.card />
                        @endfor
                    </div>
                    <div x-show="!visible" class="grid gap-4 sm:grid-cols-2 md:gap-5 lg:grid-cols-3">
                        {{-- Les trois onglets de « Mes courriers » d'abord : c'est le travail de la réceptionniste. --}}
                        @if ($this->mesCourriersATransferer !== null)
                            <x-dashboard.chiffre couleur="bleu" icone="paper-airplane" :libelle="__('À transférer')" :valeur="$this->mesCourriersATransferer" :note="__('à envoyer à un service')"
                                :href="$lienMesCourriers ? route('courriers.mes-courriers', ['onglet' => 'en_attente_de_transfert']) : null" />
                        @endif
                        @if ($this->mesCourriersEnAttenteAcceptation !== null)
                            <x-dashboard.chiffre couleur="ambre" icone="clock" :libelle="__('En attente')" :valeur="$this->mesCourriersEnAttenteAcceptation" :note="__('d\'acceptation par le service')"
                                :href="$lienMesCourriers ? route('courriers.mes-courriers', ['onglet' => 'en_cours_de_transfert']) : null" />
                        @endif
                        @if ($this->mesCourriersAcceptes !== null)
                            @php $aRemettre = $this->mesCourriersAcceptes['a_remettre']; @endphp
                            <x-dashboard.chiffre couleur="vert" icone="check-circle" :libelle="__('Acceptés')" :valeur="$this->mesCourriersAcceptes['total']" :note="$aRemettre > 0 ? null : __('aucun original à remettre')"
                                :href="$lienMesCourriers ? route('courriers.mes-courriers', ['onglet' => 'acceptes']) : null">
                                @if ($aRemettre > 0)
                                    <x-dashboard.pastille ton="attention">{{ trans_choice(':n original à remettre|:n originaux à remettre', $aRemettre, ['n' => $aRemettre]) }}</x-dashboard.pastille>
                                @endif
                            </x-dashboard.chiffre>
                        @endif

                        @foreach ([[$this->courrierEntrantAujourdhui, 'inbox-arrow-down', __('Courrier entrant'), 'ciel'], [$this->courrierSortantAujourdhui, 'arrow-up-on-square', __('Courrier sortant'), 'violet']] as [$jour, $icone, $libelle, $teinte])
                            @if ($jour !== null)
                                <x-dashboard.chiffre :couleur="$teinte" :icone="$icone" :libelle="$libelle" :valeur="$jour['total']">
                                    @if ($jour['delta'] > 0)
                                        <x-dashboard.pastille ton="succes" icone="arrow-up">{{ __(':n de plus qu\'hier', ['n' => $jour['delta']]) }}</x-dashboard.pastille>
                                    @elseif ($jour['delta'] < 0)
                                        <x-dashboard.pastille ton="danger" icone="arrow-down">{{ __(':n de moins qu\'hier', ['n' => abs($jour['delta'])]) }}</x-dashboard.pastille>
                                    @else
                                        <x-dashboard.pastille>{{ __('Comme hier') }}</x-dashboard.pastille>
                                    @endif
                                </x-dashboard.chiffre>
                            @endif
                        @endforeach

                        @if ($this->enAttenteDeTraitement !== null)
                            <x-dashboard.chiffre couleur="orange" icone="arrow-path" :libelle="__('En attente de traitement')" :valeur="$this->enAttenteDeTraitement" :note="__('courrier(s)')" />
                        @endif
                        @if ($this->courriersUrgents !== null)
                            <x-dashboard.chiffre couleur="rose" icone="bolt" :libelle="__('Courriers urgents')" :valeur="$this->courriersUrgents" :note="__('courrier(s)')" />
                        @endif
                        {{-- Compte les courriers dont la date limite est dépassée. --}}
                        @if ($this->courriersEnRetard !== null)
                            <x-dashboard.chiffre couleur="rouge" icone="exclamation-triangle" :libelle="__('En retard')" :valeur="$this->courriersEnRetard" :note="__('date limite dépassée')" />
                        @endif
                        {{-- Compte les courriers acceptés par le service mais pas encore affectés. --}}
                        @if ($this->courriersAAffecter !== null)
                            <x-dashboard.chiffre couleur="turquoise" icone="user-plus" :libelle="__('À affecter')" :valeur="$this->courriersAAffecter" :note="__('acceptés, pas encore affectés')" />
                        @endif
                    </div>
                </div>
            @endif

            @if ($this->courriersParMois !== null)
                <x-dashboard.courriers-par-mois :mois="$this->courriersParMois" />
            @endif

        {{-- Affiche le délai moyen pré-calculé, masqué sans périmètre de service. --}}
        @if ($this->delaiMoyen !== null)
            {{-- Place le récapitulatif sur toute la largeur, sous la grille des six cartes. --}}
            <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1 rounded-2xl border border-brand-border bg-white p-5 dark:border-zinc-800 dark:bg-zinc-900">
                <div class="flex items-center gap-2.5">
                    <div class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-violet-600 text-white">
                        <flux:icon.chart-bar class="size-4" />
                    </div>
                    <div class="min-w-0 flex-1">
                        <flux:text class="truncate text-xs text-zinc-500">{{ __('Délai moyen de traitement') }}</flux:text>
                        <div class="text-xl font-semibold leading-tight">
                            {{ $this->delaiMoyen['jours'] !== null ? trans_choice(':n jour|:n jours', $this->delaiMoyen['jours'], ['n' => $this->delaiMoyen['jours']]) : '-' }}
                        </div>
                    </div>
                </div>
                {{-- Laisse choisir la période du délai moyen, par défaut celle des paramètres. --}}
                <div class="flex flex-col items-end gap-1.5">
                    <div class="flex flex-wrap items-center justify-end gap-1" role="group" aria-label="{{ __('Période du délai moyen') }}">
                        @foreach (['' => __('Par défaut'), 'semaine' => __('Semaine'), '2_semaines' => __('2 semaines'), 'mois' => __('Mois'), 'personnalise' => __('Personnalisé')] as $cle => $libellePeriode)
                            <flux:button size="xs" :variant="$delaiPeriode === (string) $cle ? 'primary' : 'ghost'" wire:click="choisirDelaiPeriode('{{ $cle }}')">{{ $libellePeriode }}</flux:button>
                        @endforeach
                    </div>
                    @if ($delaiPeriode === 'personnalise')
                        <div class="flex flex-wrap items-center justify-end gap-2">
                            <flux:input type="date" size="sm" wire:model.live="delaiDebut" :max="today()->toDateString()" :aria-label="__('Du')" />
                            <flux:input type="date" size="sm" wire:model.live="delaiFin" :max="today()->toDateString()" :aria-label="__('Au')" />
                        </div>
                    @endif
                    <flux:text class="text-xs text-zinc-500">
                        {{ $this->delaiMoyen['en_calcul'] ? __('Calcul en cours…') : $this->delaiMoyen['libelle'] }}
                    </flux:text>
                </div>
            </div>
        @endif
        </div>

        <div class="col-span-12 space-y-4 md:space-y-6 xl:col-span-5">
            @if ($this->respectDesDelais !== null)
                <x-dashboard.jauge-delais :delais="$this->respectDesDelais" />
            @endif

            {{-- Affiche les tâches du jour, réservées à leur privilège. --}}
            @if ($this->tachesDuJour !== null)
                <div x-data="squeletteMinimum()" class="overflow-hidden rounded-2xl border border-brand-border bg-white dark:border-zinc-800 dark:bg-zinc-900">
                    <div wire:loading.class.remove="hidden" x-ref="sentinelle" class="hidden" aria-hidden="true"></div>
                    <div class="flex items-center gap-2 border-b border-brand-border px-4 py-3 dark:border-zinc-700">
                        <flux:icon.check-circle class="size-4 text-brand-accent" />
                        <flux:heading level="3">{{ __('Tâches du jour') }}</flux:heading>
                        @if ($this->totalTachesDuJour > 0)
                            <span class="ml-auto inline-flex min-w-6 items-center justify-center rounded-full bg-brand-accent px-2 py-0.5 text-xs font-semibold text-white">{{ $this->totalTachesDuJour }}</span>
                        @endif
                    </div>
                    {{-- Affiche un squelette de chargement, par cohérence avec le reste de la page. --}}
                    <ul x-show="visible" x-cloak class="divide-y divide-zinc-100 dark:divide-zinc-800">
                        <x-skeleton.list-items :items="3" />
                    </ul>
                    <div x-show="!visible">
                    @if ($this->tachesDuJour->isEmpty())
                        <div class="flex items-center gap-2 p-4 text-sm text-zinc-500">
                            <flux:icon.face-smile class="size-4" />
                            {{ __('Rien à traiter pour l\'instant.') }}
                        </div>
                    @else
                        {{-- Dit pour chaque tâche l'action attendue et l'échéance, triées par urgence. --}}
                        <ul class="divide-y divide-zinc-100 dark:divide-zinc-800">
                            @foreach ($this->tachesDuJour as $courrier)
                                @php
                                    $action = match ($courrier->statut) {
                                        'en_attente_de_transfert' => __('À transférer'),
                                        'en_cours_de_transfert' => __('À accepter'),
                                        'enregistre' => __('À affecter'),
                                        'affecte' => __('À démarrer'),
                                        'en_traitement' => __('À traiter'),
                                        'en_validation' => __('À valider'),
                                        'en_attente_information' => __('En attente d\'information'),
                                        default => \App\Models\Courrier::libelleStatut($courrier->statut),
                                    };
                                    $classePriorite = match ($courrier->priorite) {
                                        'urgente' => 'bg-brand-danger',
                                        'haute' => 'bg-brand-warning',
                                        default => 'bg-zinc-300 dark:bg-zinc-600',
                                    };
                                @endphp
                                <li wire:key="tache-{{ $courrier->id }}">
                                    <a href="{{ route('courriers.show', ['courrierId' => $courrier->id, 'onglet' => 'circuit']) }}" wire:navigate class="flex items-start gap-3 px-4 py-3 hover:bg-zinc-50 dark:hover:bg-zinc-800/60">
                                        <span class="mt-1.5 size-2 shrink-0 rounded-full {{ $classePriorite }}" title="{{ __('Priorité') }} : {{ __(ucfirst((string) $courrier->priorite)) }}"></span>
                                        <span class="min-w-0 flex-1">
                                            <span class="flex items-center justify-between gap-2">
                                                <span class="truncate text-sm font-semibold text-brand-accent">{{ $courrier->numero_reference }}</span>
                                                {{-- Affiche le chronomètre en direct, sans compte à rebours. --}}
                                                <x-chronometre :courrier="$courrier" :masquer-temps="true" />

                                            </span>
                                            <span class="mt-0.5 block truncate text-xs text-zinc-600 dark:text-zinc-400">{{ $courrier->objet }}</span>
                                            <span class="mt-1.5 flex items-center gap-1 text-xs font-medium text-zinc-700 dark:text-zinc-300">
                                                <flux:icon.arrow-right-circle class="size-3.5 text-brand-accent" />
                                                {{ $action }}
                                                @if ($courrier->service)
                                                    <span class="font-normal text-zinc-500">· {{ $courrier->service->code }}</span>
                                                @endif
                                            </span>
                                        </span>
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                        <div class="border-t border-brand-border p-2 text-center dark:border-zinc-700">
                            <flux:link :href="route('courriers.rechercher', ['statut' => \App\Livewire\Backend\CourrierList::STATUT_ACTIFS])" wire:navigate>
                                @if ($this->totalTachesDuJour > $this->tachesDuJour->count())
                                    {{ __('Voir les :n tâches', ['n' => $this->totalTachesDuJour]) }} →
                                @else
                                    {{ __('Voir tout') }} →
                                @endif
                            </flux:link>
                        </div>
                    @endif
                    </div>
                </div>
            @endif

            {{-- Aligne le style de la carte sur les tâches du jour et le calendrier. --}}
            @if ($this->peutVoirNotifications)
                {{-- Utilise l'enveloppe commune à toutes les notifications. --}}
                @php
                    $classesParCouleurCarte = [
                        'danger' => 'bg-brand-danger',
                        'warning' => 'bg-brand-warning',
                        'success' => 'bg-brand-success',
                        'navy' => 'bg-brand-navy',
                        'blue' => 'bg-brand-accent',
                        'neutre' => 'bg-brand-disabled-text',
                    ];
                @endphp
                <div class="overflow-hidden rounded-2xl border border-brand-border bg-white dark:border-zinc-800 dark:bg-zinc-900">
                    <div class="flex items-center gap-2 border-b border-brand-border px-4 py-3 dark:border-zinc-700">
                        <flux:icon.bell class="size-4 text-brand-accent" />
                        <flux:heading level="3">{{ __('Notifications') }}</flux:heading>
                    </div>
                    @forelse ($this->notificationsRecentes as $notification)
                        {{-- Donne une couleur de texte explicite au libellé de la carte de notifications. --}}
                        <a
                            href="{{ $notification->data['lien'] }}"
                            wire:navigate
                            @class([
                                'flex items-center gap-2 border-b border-brand-border px-4 py-2.5 last:border-b-0 hover:bg-zinc-50 dark:border-zinc-700 dark:hover:bg-zinc-800',
                                'bg-brand-accent-pale/40 dark:bg-brand-accent/10' => ! $notification->read_at,
                                '' => $notification->read_at,
                            ])
                        >
                            <div class="flex size-7 shrink-0 items-center justify-center rounded-full text-white {{ $classesParCouleurCarte[$notification->data['couleur'] ?? 'neutre'] ?? $classesParCouleurCarte['neutre'] }}">
                                <flux:icon :icon="$notification->data['icone'] ?? 'bell'" class="size-3.5" />
                            </div>
                            <flux:text @class(['truncate text-sm text-brand-text-primary', 'font-semibold' => ! $notification->read_at])>
                                {{ $notification->data['libelle'] }}
                            </flux:text>
                            @if (! $notification->read_at)
                                <span class="ms-auto size-2 shrink-0 rounded-full bg-brand-accent"></span>
                            @endif
                        </a>
                    @empty
                        <flux:text class="p-4 text-sm text-zinc-500">{{ __('Aucune notification pour l\'instant.') }}</flux:text>
                    @endforelse
                    @if ($this->notificationsRecentes->isNotEmpty())
                        <a href="{{ route('notifications.index') }}" wire:navigate class="block border-t border-brand-border px-4 py-2 text-center text-xs text-brand-accent hover:underline dark:border-zinc-700">
                            {{ __('Voir toutes les notifications') }}
                        </a>
                    @endif
                </div>
            @endif
        </div>

        <div class="col-span-12">
        {{-- Réserve ce bloc au privilège des derniers courriers. --}}
        @if ($this->derniersCourriers !== null)
        <div class="overflow-hidden rounded-2xl border border-brand-border bg-white dark:border-zinc-800 dark:bg-zinc-900">
            <div class="flex flex-wrap items-center justify-between gap-3 px-5 py-4">
                <flux:heading level="2">{{ __('Derniers courriers enregistrés') }}</flux:heading>
                {{-- Donne à la réceptionniste la recherche de l'en-tête et « Mes courriers » plutôt que la liste générale. --}}
                @if ($this->listeMesCourriers)
                    <flux:button size="sm" :href="route('courriers.mes-courriers')" wire:navigate>{{ __('Voir mes courriers') }}</flux:button>
                @elseif (auth()->user()->can('rechercher', App\Models\Courrier::class) && auth()->user()->hasPrivilege('courriers.menu_tous_les_courriers'))
                    <flux:button size="sm" :href="route('courriers.rechercher')" wire:navigate>{{ __('Voir tous') }}</flux:button>
                @endif
            </div>

            @if ($this->derniersCourriers->isEmpty())
                <flux:text class="border-t border-zinc-100 px-5 py-6 text-zinc-500 dark:border-white/5">{{ __('Aucun courrier pour l\'instant.') }}</flux:text>
            @elseif ($this->listeMesCourriers)
                {{-- Affiche les colonnes de « Mes courriers » : destination, décharge et original. --}}
                <div x-data="squeletteMinimum()" class="@container overflow-x-auto border-t border-zinc-100 dark:border-white/5">
                    <div wire:loading.class.remove="hidden" x-ref="sentinelle" class="hidden" aria-hidden="true"></div>
                    <table class="w-full text-sm">
                        <thead class="text-left">
                            <tr>
                                <th class="w-px whitespace-nowrap py-3 pl-4 pr-3 @min-[60rem]:pr-5">{{ __('Référence') }}</th>
                                <th class="py-3 pr-3 @min-[60rem]:pr-5">{{ __('Objet') }}</th>
                                <th class="py-3 pr-3 @min-[60rem]:pr-5 @max-[44rem]:hidden">{{ __('Type') }}</th>
                                <th class="py-3 pr-3 @min-[60rem]:pr-5">{{ __('Service') }}</th>
                                <th class="w-px whitespace-nowrap py-3 pr-3 @min-[60rem]:pr-5">{{ __('Décharge') }}</th>
                                <th class="w-px py-3 pr-3 @min-[60rem]:pr-5">{{ __('Original') }}</th>
                                <th class="w-px py-3 pr-4">{{ __('Date de réception') }}</th>
                            </tr>
                        </thead>
                        <tbody x-show="visible" x-cloak class="divide-y divide-zinc-200 dark:divide-zinc-700">
                            <x-skeleton.table-rows :cols="7" :rows="5" />
                        </tbody>
                        <tbody x-show="!visible" class="divide-y divide-zinc-200 dark:divide-zinc-700">
                            @foreach ($this->derniersCourriers as $courrier)
                                @php
                                    $transfert = $courrier->dernierTransfert;
                                    $accepte = $transfert?->statut === App\Models\TransfertService::ACCEPTE;
                                    $serviceLigne = $courrier->service?->nom ?? __('-');
                                @endphp
                                <tr class="cursor-pointer hover:bg-zinc-50 dark:hover:bg-zinc-800" x-on:click="window.location = '{{ route('courriers.show', $courrier->id) }}'">
                                    <td class="whitespace-nowrap py-4 pl-4 pr-3 @min-[60rem]:pr-5 font-medium">
                                        <span class="block max-w-36 truncate" title="{{ $courrier->numero_reference }}"><flux:link :href="route('courriers.show', $courrier->id)" wire:navigate class="text-brand-accent">{{ $courrier->numero_reference }}</flux:link></span>
                                    </td>
                                    <td class="w-[50%] min-w-24 py-4 pr-3 @min-[60rem]:pr-5 @max-[44rem]:w-[58%]">
                                        <div class="w-0 min-w-full truncate" title="{{ $courrier->objet }}">{{ $courrier->objet }}</div>
                                    </td>
                                    <td class="w-[20%] min-w-20 py-4 pr-3 @min-[60rem]:pr-5 text-zinc-500 @max-[44rem]:hidden">
                                        <div class="w-0 min-w-full truncate" title="{{ $courrier->type_document }}">{{ $courrier->type_document }}</div>
                                    </td>
                                    {{-- N'affiche pas de service tant que le courrier n'est pas transféré. --}}
                                    <td class="w-[30%] min-w-20 py-4 pr-3 @min-[60rem]:pr-5 text-zinc-500 @max-[44rem]:w-[42%]">
                                        <div class="w-0 min-w-full truncate" title="{{ $serviceLigne }}">{{ $serviceLigne }}</div>
                                    </td>
                                    <td class="whitespace-nowrap py-4 pr-3 @min-[60rem]:pr-5 text-zinc-500">{{ $accepte ? ($transfert->numero_decharge ?? __('-')) : __('-') }}</td>
                                    {{-- Affiche « Remis » ou « À remettre » dans l'onglet « Acceptés », sinon l'étape. --}}
                                    <td class="whitespace-nowrap py-4 pr-3 @min-[60rem]:pr-5">
                                        @if ($accepte && $transfert->original_remis_le)
                                            <span class="inline-flex items-center rounded-full bg-brand-success-light px-2 py-0.5 text-xs font-semibold text-brand-success-dark">{{ __('Remis') }}</span>
                                        @elseif ($accepte)
                                            <span class="inline-flex items-center rounded-full bg-brand-warning-light px-2 py-0.5 text-xs font-semibold text-brand-warning-dark">{{ __('À remettre') }}</span>
                                        @elseif ($courrier->statut === 'en_cours_de_transfert')
                                            <span class="text-xs text-zinc-500">{{ __('En attente') }}</span>
                                        @else
                                            <span class="text-xs text-zinc-500">{{ __('À transférer') }}</span>
                                        @endif
                                    </td>
                                    <td class="whitespace-nowrap py-4 pr-4 text-zinc-500">{{ $courrier->date_mouvement->format('d/m/Y') }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <div x-data="squeletteMinimum()" class="@container overflow-x-auto border-t border-zinc-100 dark:border-white/5">
                    <div wire:loading.class.remove="hidden" x-ref="sentinelle" class="hidden" aria-hidden="true"></div>
                    <table class="w-full text-sm">
                        {{-- Met le tableau au même format que « Tous les courriers ». --}}
                        <thead class="text-left">
                            <tr>
                                <th class="w-px whitespace-nowrap py-3 pr-3 @min-[60rem]:pr-5 pl-4">{{ __('N° Référence') }}</th>
                                <th class="py-3 pr-3 @min-[60rem]:pr-5 @max-[44rem]:hidden">{{ __('Type') }}</th>
                                <th class="py-3 pr-3 @min-[60rem]:pr-5">{{ __('Expéditeur') }}</th>
                                <th class="py-3 pr-3 @min-[60rem]:pr-5" >{{ __('Destinataire') }}</th>
                                <th class="py-3 pr-3 @min-[60rem]:pr-5">{{ __('Objet') }}</th>
                                <th class="w-px py-3 pr-3 @min-[60rem]:pr-5">{{ __('Date de réception') }}</th>
                                <th class="w-px py-3 pr-4">{{ __('Statut') }}</th>
                            </tr>
                        </thead>
                        {{-- Pilote la visibilité par l'état du squelette, avec une durée minimale garantie. --}}
                        <tbody x-show="visible" x-cloak class="divide-y divide-zinc-200 dark:divide-zinc-700">
                            <x-skeleton.table-rows :cols="6" :rows="5" />
                        </tbody>
                        <tbody x-show="!visible" class="divide-y divide-zinc-200 dark:divide-zinc-700">
                            @foreach ($this->derniersCourriers as $courrier)
                                @php
                                    $typeLigne = $courrier->type_document.' · '.($courrier->sens === 'entrant' ? __('Entrant') : __('Sortant'));
                                    $correspondantLigne = $courrier->sens === 'entrant'
                                        ? ($courrier->expediteur_organisation ?: $courrier->expediteur_nom ?: __('-'))
                                        : ($courrier->destinataire ?: __('-'));
                                    $destinataireLigne = $courrier->destinataire ?: ($courrier->service?->nom ?? __('-'));
                                @endphp
                                <tr class="cursor-pointer hover:bg-zinc-50 dark:hover:bg-zinc-800" x-on:click="window.location = '{{ route('courriers.show', $courrier->id) }}'">
                                    <td class="whitespace-nowrap py-4 pr-3 @min-[60rem]:pr-5 pl-4 font-medium">
                                        <span class="block max-w-36 truncate" title="{{ $courrier->numero_reference }}"><flux:link :href="route('courriers.show', $courrier->id)" wire:navigate class="text-brand-accent">{{ $courrier->numero_reference }}</flux:link></span>
                                    </td>
                                    {{-- Ramène les largeurs de colonnes à 100 %, pour que « Objet » ne soit pas rognée. --}}
                                    <td class="w-[14%] min-w-20 py-4 pr-3 @min-[60rem]:pr-5 text-zinc-500 @max-[44rem]:hidden">
                                        <div class="w-0 min-w-full truncate" title="{{ $typeLigne }}">{{ $typeLigne }}</div>
                                    </td>
                                    <td class="w-[20%] min-w-16 py-4 pr-3 @min-[60rem]:pr-5 text-zinc-500 @max-[44rem]:w-[24%]">
                                        <div class="w-0 min-w-full truncate" title="{{ $correspondantLigne }}">{{ $correspondantLigne }}</div>
                                    </td>
                                    <td class="w-[20%] min-w-16 py-4 pr-3 @min-[60rem]:pr-5 text-zinc-500 @max-[44rem]:w-[24%]">
                                        <div class="w-0 min-w-full truncate" title="{{ $destinataireLigne }}">{{ $destinataireLigne }}</div>
                                    </td>
                                    <td class="w-[46%] min-w-24 py-4 pr-3 @min-[60rem]:pr-5 @max-[44rem]:w-[52%]">
                                        <div class="w-0 min-w-full truncate" title="{{ $courrier->objet }}">{{ $courrier->objet }}</div>
                                    </td>
                                    <td class="whitespace-nowrap py-4 pr-3 @min-[60rem]:pr-5 text-zinc-500">{{ $courrier->date_mouvement->format('d/m/Y') }}</td>
                                    <td class="py-4 pr-4">
                                        {{-- Affiche le chronomètre à côté du statut, sans compte à rebours. --}}
                                        <div class="flex flex-wrap items-center gap-1 *:whitespace-nowrap">
                                            <x-statut-badge :statut="$courrier->statut" />
                                            <x-chronometre :courrier="$courrier" :masquer-temps="true" />
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
        @endif
        </div>
    </div>
</section>
