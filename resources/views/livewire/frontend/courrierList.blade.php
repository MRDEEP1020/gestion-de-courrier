{{-- Affiche la liste de tous les courriers, avec des cartes de chiffres, une recherche, des filtres et un tableau. --}}
{{-- Partage l'état de la section des filtres entre le bouton du bandeau et le lien de recherche avancée. --}}
<section
    class="w-full"
    x-data="{ apercuMobile: false, avance: @js($typeDocument !== '' || $statut !== '' || $priorite !== '' || $periode !== '' || $objet !== '' || $expediteur !== '' || $contenu !== '' || $confidentialite !== '' || $serviceId !== null || $dateDebut !== '' || $dateFin !== '' || $sens !== '') }"
>
    {{-- Charge la visionneuse de documents utilisée par le panneau d'aperçu. --}}
    @assets
        @vite('resources/js/document-preview.js')
    @endassets

    <flux:breadcrumbs>
        <flux:breadcrumbs.item href="{{ route('dashboard') }}" icon="home" wire:navigate></flux:breadcrumbs.item>
        <flux:breadcrumbs.item>{{ __('Courriers') }}</flux:breadcrumbs.item>
        <flux:breadcrumbs.item>{{ __('Tous les courriers') }}</flux:breadcrumbs.item>
    </flux:breadcrumbs>

    <div class="mt-3 flex flex-wrap items-start justify-between gap-4">
        <div class="flex items-center gap-3">
            <div class="flex size-11 shrink-0 items-center justify-center rounded-full bg-brand-accent text-white">
                <flux:icon.envelope class="size-5" />
            </div>
            <div>
                <flux:heading level="1">{{ __('Tous les courriers') }}</flux:heading>
                <flux:subheading>{{ __('Consultez, gérez et suivez tous les courriers de votre organisation.') }}</flux:subheading>
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            @can('create', App\Models\Courrier::class)
                <flux:button variant="primary" icon="plus" :href="route('courriers.nouveau')" wire:navigate>
                    {{ __('Nouveau courrier') }}
                </flux:button>
            @endcan
            {{-- Désactive « Importer » et « Exporter » avec une infobulle, car ils n'ont pas encore de fonction. --}}
            @can('importer', App\Models\Courrier::class)
                <flux:tooltip content="{{ __('Bientôt disponible') }}">
                    <flux:button variant="outline" icon="arrow-down-tray" disabled>{{ __('Importer') }}</flux:button>
                </flux:tooltip>
            @endcan
            @can('exporter', App\Models\Courrier::class)
                <flux:tooltip content="{{ __('Bientôt disponible') }}">
                    <flux:button variant="outline" icon="arrow-up-tray" disabled>{{ __('Exporter') }}</flux:button>
                </flux:tooltip>
            @endcan
            <flux:button variant="outline" icon="adjustments-horizontal" x-on:click="avance = !avance">
                {{ __('Filtres') }}
            </flux:button>
        </div>
    </div>

    {{-- Passe tout le contenu de gauche en deux colonnes face au panneau d'aperçu, qui démarre sous les boutons. --}}
    <div class="mt-6 grid gap-6 {{ $this->courrierApercu ? 'lg:grid-cols-[minmax(0,1fr)_380px]' : '' }}">
        <div class="space-y-6">
    {{-- Affiche quatre cartes de chiffres, compactes, avec leur tendance en dessous. --}}
    {{-- Donne à chaque carte sa propre clé de privilège. --}}
    @if ($this->statistiques !== [])
    {{-- Affiche un squelette de chargement avec le même nombre de cartes. --}}
    <div x-data="squeletteMinimum()">
        <div wire:loading.class.remove="hidden" x-ref="sentinelle" class="hidden" aria-hidden="true"></div>
        <div x-show="visible" x-cloak class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            @for ($i = 0; $i < count($this->statistiques); $i++)
                <x-skeleton.card />
            @endfor
        </div>
        <div x-show="!visible" class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        @foreach ([
            ['cle' => 'total', 'label' => __('Total courriers'), 'icon' => 'inbox', 'couleur' => 'blue'],
            ['cle' => 'enTraitement', 'label' => __('En traitement'), 'icon' => 'arrow-path', 'couleur' => 'warning'],
            ['cle' => 'termines', 'label' => __('Terminés'), 'icon' => 'check-circle', 'couleur' => 'success'],
            ['cle' => 'enErreur', 'label' => __('En erreur'), 'icon' => 'exclamation-triangle', 'couleur' => 'danger'],
        ] as $carte)
            @if (isset($this->statistiques[$carte['cle']]))
                @php $stat = $this->statistiques[$carte['cle']]; @endphp
                <div class="rounded-2xl border border-brand-border bg-white p-4 shadow-sm dark:border-zinc-700 dark:bg-zinc-900" style="border-inline-start: 4px solid var(--color-brand-{{ $carte['couleur'] }})">
                    <p class="truncate text-[11px] font-medium uppercase tracking-wider text-zinc-600">{{ $carte['label'] }}</p><div class="mt-1 text-3xl font-semibold leading-tight" style="color:var(--color-brand-{{ $carte['couleur'] }})">{{ $stat['total'] }}</div>
                    <flux:text class="mt-2 flex items-center gap-1 text-xs">
                        @if ($stat['variation'] === null)
                            <span class="truncate text-zinc-400">{{ __('Pas de donnée le mois précédent') }}</span>
                        @elseif ($stat['variation'] > 0)
                            <flux:icon.arrow-trending-up class="size-3.5 shrink-0 text-brand-success" />
                            <span class="truncate text-brand-success">+{{ $stat['variation'] }}% {{ __('vs mois précédent') }}</span>
                        @elseif ($stat['variation'] < 0)
                            <flux:icon.arrow-trending-down class="size-3.5 shrink-0 text-brand-danger" />
                            <span class="truncate text-brand-danger">{{ $stat['variation'] }}% {{ __('vs mois précédent') }}</span>
                        @else
                            <span class="truncate text-zinc-400">{{ __('Stable vs mois précédent') }}</span>
                        @endif
                    </flux:text>
                </div>
            @endif
        @endforeach
        </div>
    </div>
    @endif

    {{-- Responsable : raccourcis vers les courriers qui l'attendent (à accepter, originaux à signer). --}}
    @if ($this->peutDeciderDesTransferts && ($this->aDecider['accepter'] > 0 || $this->aDecider['signer'] > 0 || in_array($statut, ['en_cours_de_transfert', \App\Livewire\Backend\CourrierList::STATUT_ORIGINAUX_A_SIGNER], true)))
        @php
            $filtreAccepter = $statut === 'en_cours_de_transfert';
            $filtreSigner = $statut === \App\Livewire\Backend\CourrierList::STATUT_ORIGINAUX_A_SIGNER;
        @endphp
        <div class="flex flex-wrap items-center gap-2">
            <flux:text class="text-sm font-medium">{{ __('Vous attendent :') }}</flux:text>
            @if ($this->peutAccepterDesTransferts)
                <flux:button size="sm" :variant="$filtreAccepter ? 'primary' : 'outline'" icon="inbox-arrow-down" wire:click="voirADecider('accepter')">
                    {{ __('À accepter') }} ({{ $this->aDecider['accepter'] }})
                </flux:button>
            @endif
            @if ($this->peutSignerDesDecharges)
                <flux:button size="sm" :variant="$filtreSigner ? 'primary' : 'outline'" icon="pencil-square" wire:click="voirADecider('signer')">
                    {{ __('Originaux à signer') }} ({{ $this->aDecider['signer'] }})
                </flux:button>
            @endif
            @if ($filtreAccepter || $filtreSigner)
                <flux:button size="sm" variant="ghost" icon="x-mark" wire:click="voirADecider('tous')">{{ __('Tous les courriers') }}</flux:button>
                <flux:text class="w-full text-xs">{{ __('Cochez les courriers voulus (ou tous, en haut de la liste), puis acceptez-les ou signez leur réception en une fois.') }}</flux:text>
            @endif
        </div>
    @endif

    {{-- Affiche le résultat d'une recherche lancée depuis la barre de navigation. --}}
    @if ($q !== '')
        <flux:callout icon="magnifying-glass">
            <flux:callout.text>{{ __('Résultats pour « :q »', ['q' => $q]) }}</flux:callout.text>
            <x-slot name="actions">
                <flux:button size="sm" variant="ghost" wire:click="$set('q', '')">{{ __('Effacer') }}</flux:button>
            </x-slot>
        </flux:callout>
    @endif

    <div class="rounded-2xl border border-brand-border bg-white p-4 shadow-sm dark:border-zinc-700 dark:bg-zinc-900">
        <div class="flex items-center gap-3">
            <div class="flex-1">
                <flux:input wire:model.live.debounce.400ms="numero" icon="magnifying-glass" :placeholder="__('Rechercher un courrier, un expéditeur, une référence…')" />
            </div>
            <flux:button variant="ghost" size="sm" icon="adjustments-horizontal" x-on:click="avance = !avance">
                {{ __('Filtres avancés') }}
            </flux:button>
        </div>

        {{-- Ne laisse visible que la barre de recherche, les filtres étant repliés. --}}
        <div x-show="avance" x-cloak>
        <div class="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <flux:select wire:model.live="typeDocument" :label="__('Fonctionnalité')">
                <flux:select.option value="">{{ __('Toutes') }}</flux:select.option>
                @foreach (\App\Livewire\Backend\Forms\CourrierForm::typesDocument() as $type)
                    <flux:select.option value="{{ $type }}">{{ $type }}</flux:select.option>
                @endforeach
            </flux:select>

            <flux:select wire:model.live="statut" :label="__('Statut')">
                <flux:select.option value="">{{ __('Tous les statuts') }}</flux:select.option>
                <flux:select.option value="{{ \App\Livewire\Backend\CourrierList::STATUT_ACTIFS }}">{{ __('En cours (tous)') }}</flux:select.option>
                @if ($this->peutSignerDesDecharges)
                    <flux:select.option value="{{ \App\Livewire\Backend\CourrierList::STATUT_ORIGINAUX_A_SIGNER }}">{{ __('Originaux à signer (décharge)') }}</flux:select.option>
                @endif
                @foreach (array_keys(\App\Models\Courrier::LIBELLES_STATUT) as $valeurStatut)
                    <flux:select.option value="{{ $valeurStatut }}">{{ \App\Models\Courrier::libelleStatut($valeurStatut) }}</flux:select.option>
                @endforeach
            </flux:select>

            <flux:select wire:model.live="priorite" :label="__('Priorité')">
                <flux:select.option value="">{{ __('Toutes priorités') }}</flux:select.option>
                <flux:select.option value="basse">{{ __('Basse') }}</flux:select.option>
                <flux:select.option value="normale">{{ __('Normale') }}</flux:select.option>
                <flux:select.option value="haute">{{ __('Haute') }}</flux:select.option>
                <flux:select.option value="urgente">{{ __('Urgente') }}</flux:select.option>
            </flux:select>

            <flux:select wire:model.live="periode" :label="__('Période')">
                <flux:select.option value="">{{ __('Toute période') }}</flux:select.option>
                <flux:select.option value="aujourd_hui">{{ __('Aujourd\'hui') }}</flux:select.option>
                <flux:select.option value="cette_semaine">{{ __('Cette semaine') }}</flux:select.option>
                <flux:select.option value="ce_mois">{{ __('Ce mois') }}</flux:select.option>
                <flux:select.option value="cette_annee">{{ __('Cette année') }}</flux:select.option>
            </flux:select>
        </div>

        {{-- Replie la recherche avancée, sauf si un filtre avancé est déjà actif. --}}
        <div>
            <flux:separator class="my-4" />
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <flux:input wire:model.live.debounce.400ms="objet" :label="__('Objet')" />
                <flux:input wire:model.live.debounce.400ms="expediteur" :label="__('Expéditeur (nom ou organisation)')" />
                {{-- Ignore aussi côté serveur la recherche dans le contenu sans son privilège. --}}
                @if ($this->peutRechercherContenu)
                    <flux:input
                        wire:model.live.debounce.400ms="contenu"
                        :label="__('Contenu du document (texte scanné)')"
                        :description="__('Un mot ou un montant vu sur le document, même si vous ne vous souvenez plus de l\'expéditeur.')"
                        placeholder="{{ __('ex. capital, un montant, un nom cité...') }}"
                    />
                @endif

                <flux:select wire:model.live="confidentialite" :label="__('Confidentialité')" placeholder="{{ __('Tous les niveaux') }}">
                    @foreach (range(1, \App\Models\User::niveauConfidentialiteMax()) as $niveau)
                        <flux:select.option value="{{ $niveau }}">{{ __('Niveau :n', ['n' => $niveau]) }}</flux:select.option>
                    @endforeach
                </flux:select>
               @can('service', App\Models\Service::class)
                <flux:select wire:model.live="serviceId" :label="__('Service')" placeholder="{{ __('Tous les services') }}">
                    @foreach ($this->services as $service)
                        <flux:select.option value="{{ $service->id }}">{{ $service->nom }}</flux:select.option>
                    @endforeach
                </flux:select>
                @endcan


                <flux:input type="date" wire:model.live="dateDebut" :label="__('Date de réception - du')" />
                <flux:input type="date" wire:model.live="dateFin" :label="__('Date de réception - au')" />

                <flux:select wire:model.live="sens" :label="__('Sens')" placeholder="{{ __('Entrant et sortant') }}">
                    <flux:select.option value="entrant">{{ __('Entrant') }}</flux:select.option>
                    <flux:select.option value="sortant">{{ __('Sortant') }}</flux:select.option>
                </flux:select>
            </div>
        </div>

        <div class="mt-4">
            <flux:button variant="ghost" size="sm" wire:click="reinitialiser">{{ __('Réinitialiser les filtres') }}</flux:button>
        </div>
        </div>
    </div>

    {{-- Affiche le bouton de transfert groupé à tout profil qui a un privilège de transfert. --}}
    {{-- Affiche la barre d'actions seulement quand des courriers sont cochés. --}}
    @if (! empty($selectionnes) && ($this->peutTransfererAuMoinsUnCourrier || $this->peutClasserAuMoinsUnCourrier || $this->peutDeciderDesTransferts))
        <div class="flex flex-wrap items-center gap-2 rounded-xl border border-brand-border bg-white px-3 py-2 dark:border-zinc-700 dark:bg-zinc-800">
            <flux:text class="mr-auto text-sm font-medium text-brand-accent">{{ __(':n courrier(s) sélectionné(s)', ['n' => count($selectionnes)]) }}</flux:text>
            {{-- Responsable : accepter ou signer la réception de plusieurs courriers à la fois. --}}
            {{-- Sur un raccourci, seul le bouton utile est proposé ; ailleurs, les deux. --}}
            @if ($this->peutDeciderDesTransferts)
                @if ($this->peutAccepterDesTransferts && $statut !== \App\Livewire\Backend\CourrierList::STATUT_ORIGINAUX_A_SIGNER)
                    <flux:modal.trigger name="accepter-selection-modal">
                        <flux:button size="sm" variant="primary" icon="check">{{ __('Accepter la sélection') }}</flux:button>
                    </flux:modal.trigger>
                @endif
                @if ($this->peutSignerDesDecharges && $statut !== 'en_cours_de_transfert')
                    <flux:modal.trigger name="signer-selection-modal">
                        <flux:button size="sm" variant="primary" icon="pencil-square">{{ __('Signer la réception') }}</flux:button>
                    </flux:modal.trigger>
                @endif
            @endif
            @if ($this->peutTransfererAuMoinsUnCourrier)
                <flux:modal.trigger name="transferer-selection-liste-modal">
                    <flux:button size="sm" variant="primary" icon="arrow-up-tray">{{ __('Transférer la sélection') }}</flux:button>
                </flux:modal.trigger>
            @endif
            @if ($this->peutClasserAuMoinsUnCourrier)
                <flux:modal.trigger name="classer-selection-liste-modal">
                    <flux:button size="sm" variant="outline" icon="folder">{{ __('Classer la sélection') }}</flux:button>
                </flux:modal.trigger>
            @endif
            <flux:button size="sm" variant="ghost" icon="x-mark" wire:click="$set('selectionnes', [])">{{ __('Désélectionner') }}</flux:button>
        </div>
    @endif

    @if ($this->peutDeciderDesTransferts)
        {{-- Accepte en une fois : seuls les courriers transférés à votre service et encore en attente le sont. --}}
        <flux:modal name="accepter-selection-modal" class="w-full max-w-md">
            <form wire:submit="accepterSelection" class="space-y-4">
                <div>
                    <flux:heading size="lg">{{ __('Accepter les courriers sélectionnés') }}</flux:heading>
                    <flux:text class="mt-1 text-zinc-500">{{ __(':n courrier(s) sélectionné(s). Seuls ceux transférés à votre service et encore en attente seront acceptés ; l\'accueil sera prévenu qu\'il peut vous remettre les originaux.', ['n' => count($selectionnes)]) }}</flux:text>
                </div>
                <div class="flex justify-end gap-2">
                    <flux:modal.close>
                        <flux:button variant="ghost">{{ __('Annuler') }}</flux:button>
                    </flux:modal.close>
                    <flux:button type="submit" variant="primary" icon="check">{{ __('Accepter') }}</flux:button>
                </div>
            </form>
        </flux:modal>

        {{-- Signe en une fois la réception des originaux reçus : une décharge signée par courrier. --}}
        <flux:modal name="signer-selection-modal" class="w-full max-w-md">
            <form wire:submit="signerSelection" class="space-y-4">
                <div>
                    <flux:heading size="lg">{{ __('Signer la réception des originaux') }}</flux:heading>
                    <flux:text class="mt-1 text-zinc-500">{{ __(':n courrier(s) sélectionné(s). En signant, vous confirmez avoir reçu leurs originaux papier : votre nom figurera sur chaque décharge. Seules les décharges de votre entité encore sans signature seront signées.', ['n' => count($selectionnes)]) }}</flux:text>
                </div>
                <div class="flex justify-end gap-2">
                    <flux:modal.close>
                        <flux:button variant="ghost">{{ __('Annuler') }}</flux:button>
                    </flux:modal.close>
                    <flux:button type="submit" variant="primary" icon="pencil-square">{{ __('Signer la réception') }}</flux:button>
                </div>
            </form>
        </flux:modal>
    @endif

    @if ($this->peutTransfererAuMoinsUnCourrier)
        {{-- Transfère les courriers « en attente de transfert » vers un seul service. --}}
        <flux:modal name="transferer-selection-liste-modal" class="w-full max-w-md">
            <form wire:submit="transfererSelection" class="space-y-4">
                <div>
                    <flux:heading size="lg">{{ __('Transférer au service') }}</flux:heading>
                    <flux:text class="mt-1 text-zinc-500">{{ __(':n courrier(s) sélectionné(s). Le responsable du service devra les accepter avant que vous lui remettiez les originaux.', ['n' => count($selectionnes)]) }}</flux:text>
                </div>

                @include('partials.cascade-service')

                <div class="flex justify-end gap-2">
                    <flux:modal.close>
                        <flux:button variant="ghost">{{ __('Annuler') }}</flux:button>
                    </flux:modal.close>
                    <flux:button type="submit" variant="primary">{{ __('Confirmer le transfert') }}</flux:button>
                </div>
            </form>
        </flux:modal>
    @endif

    {{-- Affiche le bouton de classement groupé dès que l'utilisateur a accès à un dossier. --}}
    @if ($this->peutClasserAuMoinsUnCourrier)
        <flux:modal name="classer-selection-liste-modal" class="w-full max-w-sm">
            <form wire:submit="classerSelection" class="space-y-4">
                <flux:heading size="lg">{{ __('Classer dans un dossier') }}</flux:heading>
                <flux:text class="text-zinc-500">{{ __(':n courrier(s) sélectionné(s).', ['n' => count($selectionnes)]) }}</flux:text>

                {{-- Applique les mêmes correctifs que la fenêtre « Classer dans un dossier » de la fiche. --}}
                <flux:select wire:model="dossierChoisi" :label="__('Dossier')">
                    <flux:select.option value="">{{ __('Choisir un dossier') }}</flux:select.option>
                    @foreach ($this->dossiersAccessibles as $dossier)
                        <flux:select.option value="{{ $dossier->id }}">{{ $dossier->nom }}</flux:select.option>
                    @endforeach
                </flux:select>

                <div class="flex justify-end gap-2">
                    <flux:modal.close>
                        <flux:button variant="ghost">{{ __('Annuler') }}</flux:button>
                    </flux:modal.close>
                    <flux:button type="submit" variant="primary">{{ __('Confirmer le classement') }}</flux:button>
                </div>
            </form>
        </flux:modal>
    @endif

    <div>
        <flux:heading level="2" class="text-base">{{ __('Liste des courriers') }} ({{ $this->resultats->total() }})</flux:heading>

        <div class="mt-3">
            @if ($this->resultats->isEmpty())
                <flux:text class="text-zinc-500">{{ __('Aucun courrier ne correspond à ces critères.') }}</flux:text>
            @else
                <div x-data="squeletteMinimum()" class="@container overflow-x-auto rounded-2xl border border-brand-border bg-white shadow-sm dark:border-zinc-700 dark:bg-zinc-900">
                    <div wire:loading.class.remove="hidden" x-ref="sentinelle" class="hidden" aria-hidden="true"></div>
                    {{-- Met le tableau au format de référence : en-têtes en petites capitales soulignés d'un trait. --}}
                    <table class="w-full text-sm">
                        <thead class="border-b border-brand-border bg-brand-surface-soft text-left text-xs font-semibold uppercase tracking-wide text-zinc-500 dark:border-zinc-400 dark:text-zinc-400">
                            <tr>
                                <th class="w-4 py-3 pl-4 pr-3" wire:click.stop>
                                    <input
                                        type="checkbox"
                                        class="rounded border-zinc-300"
                                        wire:click="basculerSelectionPage"
                                        @checked($this->resultats->isNotEmpty() && $this->resultats->pluck('id')->diff($selectionnes)->isEmpty())
                                    />
                                </th>
                                <th class="w-px whitespace-nowrap py-3 pr-3 @min-[60rem]:pr-5" wire:click.stop="trierPar('numero_reference')">
                                    <button type="button" class="inline-flex items-center gap-1 uppercase tracking-wide hover:text-zinc-800 dark:hover:text-zinc-300">
                                        {{ __('N° Courrier') }}
                                        <flux:icon.chevron-up-down class="size-3.5" />
                                    </button>
                                </th>
                                {{-- Sépare l'expéditeur et le destinataire en deux colonnes. --}}
                                <th class="py-3 pr-3 @min-[60rem]:pr-5">{{ __('Expéditeur') }}</th>
                                <th class="py-3 pr-3 @min-[60rem]:pr-5 @max-[60rem]:hidden">{{ __('Destinataire') }}</th>
                                <th class="py-3 pr-3 @min-[60rem]:pr-5">{{ __('Objet') }}</th>
                                @if ($this->contenu !== '' && $this->peutRechercherContenu)
                                    <th class="py-3 pr-3 @min-[60rem]:pr-5">{{ __('Extrait du document') }}</th>
                                @endif
                                <th class="w-px whitespace-nowrap py-3 pr-3 @min-[60rem]:pr-5 @max-[44rem]:hidden">{{ __('Date de réception') }}</th>
                                <th class="w-px py-3 pr-3 @min-[60rem]:pr-5">{{ __('Statut') }}</th>
                                {{-- Masque le libellé visuellement mais le garde pour les lecteurs d'écran. --}}
                                <th class="relative w-px py-3 pr-4"><span class="sr-only">{{ __('Actions') }}</span></th>
                            </tr>
                        </thead>
                        {{-- Affiche un squelette de tableau avec le même nombre de colonnes que l'en-tête. --}}
                        <tbody x-show="visible" x-cloak class="divide-y divide-zinc-200 dark:divide-zinc-700">
                            <x-skeleton.table-rows :cols="$this->contenu !== '' && $this->peutRechercherContenu ? 9 : 8" />
                        </tbody>
                        <tbody x-show="!visible" class="divide-y divide-zinc-200 dark:divide-zinc-700">
                            @foreach ($this->resultats as $courrier)
                                <tr
                                    wire:key="ligne-{{ $courrier->id }}"
                                    wire:click="ouvrirApercu({{ $courrier->id }})"
                                    x-on:click="apercuMobile = true"
                                    class="cursor-pointer hover:bg-zinc-50 dark:hover:bg-zinc-800"
                                    @class(['bg-brand-accent/5' => $this->courrierApercu?->id === $courrier->id])
                                >
                                    @php
                                        $expediteurLigne = $courrier->expediteur_organisation ?: $courrier->expediteur_nom ?: __('-');
                                        $destinataireLigne = $courrier->destinataire ?: ($courrier->service?->nom ?? __('-'));
                                        // Règle les largeurs des colonnes de texte, avec le destinataire masqué sur une carte étroite.
                                        $avecExtrait = $this->contenu !== '' && $this->peutRechercherContenu;
                                    @endphp
                                    <td class="py-4 pl-4 pr-3" wire:click.stop>
                                        <input type="checkbox" class="rounded border-zinc-300" wire:model.live="selectionnes" value="{{ $courrier->id }}" />
                                    </td>
                                    <td class="whitespace-nowrap py-4 pr-3 @min-[60rem]:pr-5 font-medium text-brand-accent">
                                        <span class="block max-w-36 truncate" title="{{ $courrier->numero_reference }}">{{ $courrier->numero_reference }}</span>
                                    </td>
                                    <td class="{{ $avecExtrait ? 'w-[18%] @max-[60rem]:w-[25%]' : 'w-[22%] @max-[60rem]:w-[30%]' }} min-w-20 py-4 pr-3 @min-[60rem]:pr-5">
                                        <div class="w-0 min-w-full truncate text-zinc-800 dark:text-zinc-200" title="{{ $expediteurLigne }}">{{ $expediteurLigne }}</div>
                                    </td>
                                    <td class="{{ $avecExtrait ? 'w-[10%]' : 'w-[12%]' }} min-w-16 py-4 pr-3 @min-[60rem]:pr-5 @max-[60rem]:hidden">
                                        <div class="w-0 min-w-full truncate text-zinc-600 dark:text-zinc-400" title="{{ $destinataireLigne }}">{{ $destinataireLigne }}</div>
                                    </td>
                                    <td class="{{ $avecExtrait ? 'w-[42%] @max-[60rem]:w-[45%]' : 'w-[66%] @max-[60rem]:w-[70%]' }} min-w-22 @min-[60rem]:min-w-32 py-4 pr-3 @min-[60rem]:pr-5">
                                        <div class="flex w-0 min-w-full items-center gap-1.5">
                                            <span class="min-w-0 truncate" title="{{ $courrier->objet }}">{{ $courrier->objet }}</span>
                                        @if ($courrier->confidentialite > 1)
                                            {{-- Colore la confidentialité en bleu marine, qui n'a pas de couleur dédiée. --}}
                                            <span class="inline-flex shrink-0 items-center whitespace-nowrap rounded-md bg-brand-navy px-1.5 py-0.5 text-xs font-semibold text-white">
                                                {{ __('Niveau :n', ['n' => $courrier->confidentialite]) }}
                                            </span>
                                        @endif
                                        </div>
                                    </td>
                                    @if ($this->contenu !== '' && $this->peutRechercherContenu)
                                        <td class="w-[30%] min-w-22 py-4 pr-3 @min-[60rem]:pr-5 text-zinc-500 italic"><div class="w-0 min-w-full truncate" title="{{ $this->extraitTexteOcr($courrier) }}">{{ $this->extraitTexteOcr($courrier) ?? __('-') }}</div></td>
                                    @endif
                                    <td class="whitespace-nowrap py-4 pr-3 @min-[60rem]:pr-5 text-zinc-600 @max-[44rem]:hidden">{{ $courrier->date_mouvement->format('d/m/Y') }}</td>
                                    <td class="py-4 pr-3 @min-[60rem]:pr-5">
                                        {{-- Affiche le chronomètre à côté du statut, comme sur la fiche et le tableau de bord. --}}
                                        <div class="flex items-center gap-1 whitespace-nowrap @max-[44rem]:flex-col @max-[44rem]:items-start">
                                            <x-statut-badge :statut="$courrier->statut" class="rounded-md! px-2! font-semibold!" />
                                            <x-chronometre :courrier="$courrier" :masquer-temps="true" />
                                        </div>
                                    </td>
                                    <td class="py-4 pr-4 text-center" wire:click.stop>
                                        <flux:dropdown position="bottom" align="end">
                                            <flux:button variant="ghost" size="xs" icon="ellipsis-horizontal" square :aria-label="__('Actions')" />
                                            <flux:menu>
                                                <flux:menu.item icon="eye" :href="route('courriers.show', $courrier->id)" wire:navigate>
                                                    {{ __('Voir') }}
                                                </flux:menu.item>
                                                @can('update', $courrier)
                                                    <flux:menu.item icon="pencil-square" :href="route('courriers.modifier', $courrier->id)" wire:navigate>
                                                        {{ __('Modifier') }}
                                                    </flux:menu.item>
                                                @endcan
                                            </flux:menu>
                                        </flux:dropdown>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="mt-4">
                    {{ $this->resultats->links() }}
                </div>
            @endif
        </div>
    </div>
        </div>
        {{-- Ferme la liste et la colonne de gauche, le panneau suivant étant un voisin dans la grille. --}}

        @if ($this->courrierApercu)
            @php $courrier = $this->courrierApercu; @endphp
            {{-- Réutilise la visionneuse du formulaire d'enregistrement pour le panneau d'aperçu. --}}
            <div
                wire:key="panneau-apercu-{{ $courrier->id }}"
                x-data="squeletteMinimum()"
                class="self-start rounded-2xl border border-brand-border bg-white shadow-sm max-lg:fixed max-lg:inset-0 max-lg:z-50 max-lg:overflow-y-auto max-lg:overscroll-contain max-lg:rounded-none max-lg:border-0 max-lg:transition max-lg:duration-200 dark:border-zinc-700 dark:bg-zinc-900"
                :class="apercuMobile ? 'max-lg:visible max-lg:translate-x-0' : 'max-lg:invisible max-lg:translate-x-full'"
            >
                {{-- Affiche toujours le panneau, sans bouton pour le fermer. --}}
                <div wire:loading.class.remove="hidden" x-ref="sentinelle" class="hidden" aria-hidden="true"></div>
                <div class="flex items-center gap-2 border-b border-brand-border p-4 max-lg:sticky max-lg:top-0 max-lg:z-10 max-lg:bg-white dark:border-zinc-700 dark:max-lg:bg-zinc-900">
                    <flux:icon.information-circle class="size-4 text-brand-accent" />
                    <flux:heading level="3">{{ __('Aperçu du courrier') }}</flux:heading>
                    {{-- Réserve ce bouton aux petits écrans. --}}
                    <flux:button size="sm" variant="ghost" icon="x-mark" class="ml-auto lg:hidden" x-on:click="apercuMobile = false">{{ __('Fermer') }}</flux:button>
                </div>

                {{-- Affiche un squelette quand le panneau se recharge après un changement de ligne ou de filtre. --}}
                <div x-show="visible" x-cloak>
                    <x-skeleton.panel />
                </div>

                <div x-show="!visible" class="p-4">
                    {{-- Masque le contenu tant que le service n'a pas accepté le courrier. --}}
                    @if ($courrier->fichier_path && auth()->user()->cannot('voirContenu', $courrier))
                        <x-apercu.contenu-masque />
                                            <div class="mt-4 flex items-center justify-between">
                        <div class="flex items-center gap-2">
                            @can('update', $courrier)
                                <flux:button size="sm" variant="primary" icon="pencil-square" :href="route('courriers.modifier', $courrier->id)" wire:navigate>
                                    {{ __('Éditer') }}
                                </flux:button>
                            @endcan
                            {{-- Permet la suppression logique avec un motif obligatoire, jamais d'un courrier archivé. --}}
                            @can('delete', $courrier)
                                <flux:modal.trigger name="courrier-suppression">
                                    <flux:button size="sm" variant="danger" icon="trash">{{ __('Supprimer') }}</flux:button>
                                </flux:modal.trigger>
                            @endcan
                        </div>
                    </div>
                    @elseif ($courrier->fichier_path)
                        {{-- Affiche l'aperçu sécurisé en pages filigranées. --}}
                        <div
                            wire:ignore
                            x-data="{
                                erreur: null,
                                zoom: 100,
                                pageActuelle: 1,
                                numPages: 1,
                                url: @js(route('apercus.manifeste', ['courrier', $courrier->id])),
                                instance() {
                                    const apercu = window.DocumentPreview.obtenir(this.url + ':liste');
                                    apercu.boite = document.getElementById('apercu-liste-{{ $courrier->id }}-corps');
                                    apercu.conteneur = document.getElementById('apercu-liste-{{ $courrier->id }}-conteneur');

                                    return apercu;
                                },
                                async init() {
                                    try {
                                        const apercu = this.instance();
                                        // Fait glisser le document plutôt que de viser la barre de défilement une fois zoomé.
                                        window.DocumentPreview.activerDeplacement(apercu.boite);
                                        // Zoome avec Ctrl ou Cmd et la molette, sans guillemet droit dans ce commentaire, qui casserait l'attribut.
                                        window.DocumentPreview.activerZoomMolette(apercu.boite, (pas) => this.zoomer(Math.min(Math.max(this.zoom + pas, 50), 200)));
                                        await apercu.charger(this.url, apercu.boite, apercu.conteneur);
                                        this.zoom = Math.round((apercu.echelle / apercu.echelleBase) * 100);
                                        this.pageActuelle = apercu.pageActuelle;
                                        this.numPages = apercu.numPages;
                                    } catch (e) {
                                        console.error('[aperçu courrier liste]', e);
                                        this.erreur = e.message ?? String(e);
                                    }
                                },
                                async zoomer(nouveauZoom) {
                                    this.zoom = nouveauZoom;

                                    try {
                                        await this.instance().zoomer(this.zoom);
                                    } catch (e) {
                                        console.error('[aperçu courrier liste] zoom', e);
                                        this.erreur = e.message ?? String(e);
                                    }
                                },
                                zoomIn() { this.zoomer(Math.min(this.zoom + 25, 200)); },
                                zoomOut() { this.zoomer(Math.max(this.zoom - 25, 50)); },
                                async pageSuivante() {
                                    try {
                                        const apercu = this.instance();
                                        await apercu.pageSuivante();
                                        this.pageActuelle = apercu.pageActuelle;
                                    } catch (e) {
                                        console.error('[aperçu courrier liste] page suivante', e);
                                        this.erreur = e.message ?? String(e);
                                    }
                                },
                                async pagePrecedente() {
                                    try {
                                        const apercu = this.instance();
                                        await apercu.pagePrecedente();
                                        this.pageActuelle = apercu.pageActuelle;
                                    } catch (e) {
                                        console.error('[aperçu courrier liste] page précédente', e);
                                        this.erreur = e.message ?? String(e);
                                    }
                                },
                            }"
                            x-init="init()"
                        >
                            <x-apercu.barre-outils
                                variant="panneau"
                                :nom-fichier="basename($courrier->fichier_path)"
                                :agrandir-evenement="'apercu-liste-agrandi-'.$courrier->id"
                            />
                            <x-apercu.visionneuse id="apercu-liste-{{ $courrier->id }}" />
                        </div>

                        {{-- Ouvre l'aperçu agrandi, avec la hauteur imposée sur la fenêtre elle-même. --}}
                        <div
                            wire:key="apercu-liste-agrandi-{{ $courrier->id }}"
                            wire:ignore
                            x-data="{
                                erreur: null,
                                zoom: 100,
                                url: @js(route('apercus.manifeste', ['courrier', $courrier->id])),
                                pageActuelle: 1,
                                numPages: 1,
                                instance() {
                                    const apercu = window.DocumentPreview.obtenir(this.url + ':liste-agrandi');
                                    apercu.boite = document.getElementById('apercu-liste-agrandi-{{ $courrier->id }}-corps');
                                    apercu.conteneur = document.getElementById('apercu-liste-agrandi-{{ $courrier->id }}-conteneur');

                                    return apercu;
                                },
                                async rendre() {
                                    try {
                                        const apercu = this.instance();
                                        window.DocumentPreview.activerDeplacement(apercu.boite);
                                        // Zoome avec Ctrl ou Cmd et la molette, sans guillemet droit dans ce commentaire, qui casserait l'attribut.
                                        window.DocumentPreview.activerZoomMolette(apercu.boite, (pas) => this.zoomer(Math.min(Math.max(this.zoom + pas, 50), 200)));
                                        await apercu.charger(this.url, apercu.boite, apercu.conteneur, true, true);
                                        this.zoom = Math.round((apercu.echelle / apercu.echelleBase) * 100);
                                        this.pageActuelle = apercu.pageActuelle;
                                        this.numPages = apercu.numPages;
                                    } catch (e) {
                                        console.error('[aperçu liste agrandi]', e);
                                        this.erreur = e.message ?? String(e);
                                    }
                                },
                                async zoomer(nouveauZoom) {
                                    this.zoom = nouveauZoom;

                                    try {
                                        await this.instance().zoomer(this.zoom);
                                    } catch (e) {
                                        console.error('[aperçu liste agrandi] zoom', e);
                                        this.erreur = e.message ?? String(e);
                                    }
                                },
                                zoomIn() { this.zoomer(Math.min(this.zoom + 25, 200)); },
                                zoomOut() { this.zoomer(Math.max(this.zoom - 25, 50)); },
                                async pageSuivante() {
                                    try {
                                        const apercu = this.instance();
                                        await apercu.pageSuivante();
                                        this.pageActuelle = apercu.pageActuelle;
                                    } catch (e) {
                                        console.error('[aperçu liste agrandi] page suivante', e);
                                        this.erreur = e.message ?? String(e);
                                    }
                                },
                                async pagePrecedente() {
                                    try {
                                        const apercu = this.instance();
                                        await apercu.pagePrecedente();
                                        this.pageActuelle = apercu.pageActuelle;
                                    } catch (e) {
                                        console.error('[aperçu liste agrandi] page précédente', e);
                                        this.erreur = e.message ?? String(e);
                                    }
                                },
                            }"
                            x-on:modal-show.document="if ($event.detail.name === 'apercu-liste-agrandi-{{ $courrier->id }}') { rendre(); }"
                        >
                            {{-- Évite de forcer l'affichage de la fenêtre, qui laissait un grand espace vide. --}}
                            <flux:modal name="apercu-liste-agrandi-{{ $courrier->id }}" variant="bare" class="h-[88vh]! max-h-[88vh]! w-full! max-w-7xl! overflow-hidden! rounded-xl! bg-white! p-0! shadow-lg! dark:bg-zinc-900!">
                                <div class="flex h-full min-h-0 flex-col">
                                    <x-apercu.barre-outils
                                        variant="modale"
                                        :nom-fichier="basename($courrier->fichier_path)"
                                        :numero-reference="$courrier->numero_reference"
                                        :fermer-modale="'apercu-liste-agrandi-'.$courrier->id"
                                    />

                                    <div class="flex min-h-0 flex-1 flex-col min-[900px]:flex-row">
                                        <x-apercu.visionneuse id="apercu-liste-agrandi-{{ $courrier->id }}" grandir />
                                        <div class="h-64 shrink-0 min-[900px]:h-auto min-[900px]:w-90">
                                            <x-apercu.panneau-correspondance
                                                :objet="$courrier->objet"
                                                :numero-reference="$courrier->numero_reference"
                                                :expediteur-nom="$courrier->expediteur_nom"
                                                :expediteur-organisation="$courrier->expediteur_organisation"
                                                :expediteur-fonction="$courrier->expediteur_fonction"
                                                :expediteur-adresse="$courrier->expediteur_adresse"
                                                :expediteur-telephone="$courrier->expediteur_telephone"
                                                :expediteur-email="$courrier->expediteur_email"
                                                :destinataire="$courrier->destinataire"
                                                :date="$courrier->date_mouvement"
                                                :nom-fichier="basename($courrier->fichier_path)"
                                            />
                                        </div>
                                    </div>
                                </div>
                            </flux:modal>
                        </div>
                    @else
                        <div class="flex h-40 flex-col items-center justify-center gap-2 rounded-lg border border-dashed border-brand-border bg-white text-center">
                            <flux:icon.document class="size-8 text-brand-text-muted" />
                            <span class="text-sm text-brand-text-secondary">{{ __('Aucun document numérisé pour ce courrier.') }}</span>
                        </div>
                    @endif

                    <flux:separator class="my-4" text="{{ __('Informations du courrier') }}" />

                    <dl class="space-y-3 text-sm">
                        <div class="flex items-start gap-2">
                            <flux:icon.user class="mt-0.5 size-4 shrink-0 text-zinc-400" />
                            <div>
                                <dt class="text-zinc-500">{{ __('Expéditeur') }}</dt>
                                <dd class="font-medium">{{ $courrier->expediteur_organisation ?: $courrier->expediteur_nom ?: __('-') }}</dd>
                            </div>
                        </div>
                        <div class="flex items-start gap-2">
                            <flux:icon.users class="mt-0.5 size-4 shrink-0 text-zinc-400" />
                            <div>
                                <dt class="text-zinc-500">{{ __('Destinataire') }}</dt>
                                <dd class="font-medium">{{ $courrier->destinataire ?: __('-') }}</dd>
                            </div>
                        </div>
                        <div>
                            <dt class="text-zinc-500">{{ __('Objet') }}</dt>
                            <dd class="font-medium">{{ $courrier->objet }}</dd>
                        </div>
                        <div class="flex items-start gap-2">
                            <flux:icon.calendar class="mt-0.5 size-4 shrink-0 text-zinc-400" />
                            <div>
                                <dt class="text-zinc-500">{{ __('Date de réception') }}</dt>
                                <dd class="font-medium">{{ $courrier->dateReceptionAffichee() }}</dd>
                            </div>
                        </div>
                        <div>
                            <dt class="text-zinc-500">{{ __('Statut') }}</dt>
                            <dd class="mt-1"><x-statut-avec-echeance :courrier="$courrier" :masquer-temps="true" /></dd>
                        </div>
                        @if ($courrier->piecesJointes->isNotEmpty() && auth()->user()->can('voirPiecesJointes', $courrier))
                            <div class="flex items-start gap-2">
                                <flux:icon.paper-clip class="mt-0.5 size-4 shrink-0 text-zinc-400" />
                                <div>
                                    <dt class="text-zinc-500">{{ __('Pièce(s) jointe(s)') }}</dt>
                                    {{-- Affiche l'aperçu sécurisé, sans téléchargement. --}}
                                    @php $peutVoirContenuPj = auth()->user()->can('voirContenu', $courrier); @endphp
                                    @foreach ($courrier->piecesJointes as $pieceJointe)
                                        <dd class="font-medium">
                                            @if ($peutVoirContenuPj)
                                                <x-apercu.piece-jointe :piece-jointe="$pieceJointe" suffixe="liste" :reference="$courrier->numero_reference" />
                                            @else
                                                {{ $pieceJointe->nom_original }}
                                            @endif
                                        </dd>
                                    @endforeach
                                </div>
                            </div>
                        @endif
                    </dl>



                    @can('delete', $courrier)
                        <flux:modal name="courrier-suppression" class="md:w-md">
                            <div class="space-y-4">
                                <flux:heading size="lg">{{ __('Supprimer le courrier :ref ?', ['ref' => $courrier->numero_reference]) }}</flux:heading>
                                <flux:text>{{ __('Le courrier disparaîtra des listes et des recherches. Il reste conservé en base avec tout son historique (suppression logique) ; le motif est enregistré dans l\'historique.') }}</flux:text>
                                <flux:textarea wire:model="motifSuppression" :label="__('Motif de la suppression')" rows="3" required label:class="champ-obligatoire" />
                                <div class="flex justify-end gap-2">
                                    <flux:modal.close>
                                        <flux:button variant="ghost">{{ __('Annuler') }}</flux:button>
                                    </flux:modal.close>
                                    <flux:button variant="danger" icon="trash" wire:click="supprimerCourrier({{ $courrier->id }})">{{ __('Supprimer') }}</flux:button>
                                </div>
                            </div>
                        </flux:modal>
                    @endcan
                </div>
            </div>
        @endif
    </div>
</section>
