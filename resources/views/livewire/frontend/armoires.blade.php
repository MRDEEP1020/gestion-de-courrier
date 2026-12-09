{{-- Affiche les armoires du bureau, étagère par étagère, avec la recherche et les fichiers du dossier choisi. --}}
<section class="w-full">
    <flux:breadcrumbs>
        <flux:breadcrumbs.item href="{{ route('dashboard') }}" icon="home" wire:navigate></flux:breadcrumbs.item>
        <flux:breadcrumbs.item>{{ __('Dossiers & Archives') }}</flux:breadcrumbs.item>
        <flux:breadcrumbs.item>{{ __('Armoires') }}</flux:breadcrumbs.item>
    </flux:breadcrumbs>

    <div class="mt-3 flex flex-wrap items-center justify-between gap-4">
        <div class="flex items-center gap-4">
            <div class="flex size-16 shrink-0 items-center justify-center rounded-full bg-[#0b4cf0] text-[#fff] shadow-lg shadow-blue-600/30">
                <x-armoire-icone class="size-8" />
            </div>
            <div>
                <flux:heading level="1" class="text-3xl! font-bold! text-[#0d1b6e]! dark:text-[#fff]!">{{ __('Armoires') }}</flux:heading>
                <flux:subheading>
                    @if ($this->proprietaireId === auth()->id())
                        {{ __('Vos armoires : retrouvez un dossier comme au bureau, l\'armoire, l\'étagère, puis ses fichiers.') }}
                    @else
                        {{ __('Armoires de :nom.', ['nom' => $this->proprietaire?->name]) }}
                    @endif
                </flux:subheading>
            </div>
        </div>
        <div class="flex flex-wrap items-center gap-3">
            {{-- Qui gère tous les dossiers peut afficher les armoires d'une autre personne. --}}
            @if ($this->peutGerer)
                <div class="w-64">
                    <flux:select wire:model.live="personne" :aria-label="__('Armoires de')">
                        <flux:select.option value="">{{ __('Mes armoires') }}</flux:select.option>
                        @foreach ($this->personnes as $quelquun)
                            @continue ($quelquun->id === auth()->id())
                            <flux:select.option value="{{ $quelquun->id }}">{{ __('Armoires de :nom', ['nom' => $quelquun->name]) }}</flux:select.option>
                        @endforeach
                    </flux:select>
                </div>
            @endif
            @if ($this->peutCreer)
                <button type="button" wire:click="ouvrirArmoire" class="flex cursor-pointer items-center gap-2 rounded-xl bg-[#0b4cf0] px-5 py-3 text-sm font-semibold text-[#fff] shadow-lg shadow-blue-600/30 hover:bg-[#0a41cc]">
                    <flux:icon.plus class="size-5" /> {{ __('Nouvelle armoire') }}
                </button>
            @endif
        </div>
    </div>

    <div class="mt-5">
        <flux:input wire:model.live.debounce.400ms="recherche" icon="magnifying-glass" clearable class="[&_input]:h-12! [&_input]:rounded-2xl!"
            :placeholder="__('Nom d\'un dossier, référence, objet ou expéditeur d\'un courrier…')" />
    </div>

    @if (mb_strlen(trim($recherche)) >= 2)
        <div class="mt-3 rounded-2xl border border-brand-border bg-white p-3 dark:border-zinc-800 dark:bg-zinc-900">
            @forelse ($this->resultats as $resultat)
                <button type="button" wire:key="resultat-{{ $resultat['dossier']->id }}" wire:click="choisir({{ $resultat['dossier']->id }})"
                    class="flex w-full cursor-pointer flex-wrap items-center gap-x-3 gap-y-1 rounded-lg px-3 py-2 text-left text-sm hover:bg-brand-surface-soft">
                    <flux:icon.folder class="size-4 shrink-0 text-brand-accent" />
                    <span class="font-semibold">{{ $resultat['dossier']->nom }}</span>
                    <span class="text-brand-text-secondary">{{ $resultat['dossier']->emplacement() ?? __('Pas encore rangé dans une armoire') }}</span>
                    @foreach ($resultat['courriers'] as $courrier)
                        <span class="w-full pl-7 text-xs text-brand-text-secondary">{{ $courrier->numero_reference }} — {{ $courrier->objet }}</span>
                    @endforeach
                </button>
            @empty
                <flux:text class="px-3 py-2 text-sm">{{ __('Aucun dossier trouvé.') }}</flux:text>
            @endforelse
        </div>
    @endif

    {{-- Reprend les localisations déjà écrites à la main : un clic crée l'armoire et y range les dossiers. --}}
    @foreach ($this->suggestions as $nomArmoire => $dossiers)
        <div wire:key="suggestion-{{ \Illuminate\Support\Str::slug($nomArmoire) }}" class="mt-4 flex flex-wrap items-center gap-3 rounded-2xl border border-brand-accent bg-white p-4 dark:bg-zinc-900">
            <flux:icon.light-bulb class="size-6 shrink-0 text-brand-accent" />
            <p class="min-w-0 flex-1 basis-60 text-sm">
                {{ __('Vous avez noté « :nom » sur :liste.', ['nom' => $nomArmoire, 'liste' => $dossiers->pluck('nom')->join(', ', ' '.__('et').' ')]) }}
            </p>
            <flux:button size="sm" variant="primary" icon="archive-box" wire:click="creerDepuisLocalisation('{{ $nomArmoire }}')">
                {{ $this->armoires->contains(fn ($a) => mb_strtolower($a->nom) === mb_strtolower($nomArmoire)) ? __('Ranger dans :nom', ['nom' => $nomArmoire]) : __('Créer :nom et ranger', ['nom' => $nomArmoire]) }}
            </flux:button>
        </div>
    @endforeach

    <div @class(['mt-5 grid items-start gap-6', 'lg:grid-cols-[300px_minmax(0,1fr)]' => $this->armoires->isNotEmpty(), 'xl:grid-cols-[260px_minmax(0,1fr)_330px]' => $this->selection && $this->armoires->isNotEmpty()])>
        {{-- Liste des armoires : un clic ouvre celle choisie. --}}
        @if ($this->armoires->isNotEmpty())
            <nav class="max-h-[75vh] space-y-2 overflow-y-auto rounded-2xl border border-brand-border bg-white p-2 shadow-sm lg:sticky lg:top-20 dark:border-zinc-800 dark:bg-zinc-900" aria-label="{{ __('Armoires') }}">
                @foreach ($this->armoires as $item)
                    @php
                        $active = $this->armoireOuverte?->id === $item->id;
                        $trouves = $this->resultats->filter(fn ($r) => $r['dossier']->armoire_id === $item->id)->count();
                        $pastille = $loop->iteration % 3 === 0 ? 'bg-[#8b46e8]' : 'bg-[#f5b21a]';
                    @endphp
                    <button type="button" wire:key="liste-{{ $item->id }}" wire:click="ouvrir({{ $item->id }})" @if ($active) aria-current="true" @endif
                        @class(['flex w-full cursor-pointer items-center gap-3 rounded-xl px-3 py-3 text-left transition', 'bg-[#0b4cf0] text-[#fff] shadow-md shadow-blue-600/30' => $active, 'hover:bg-brand-surface-soft' => ! $active])>
                        <span @class(['flex size-11 shrink-0 items-center justify-center rounded-lg text-[#fff]', 'bg-[#2a66f5]' => $active, $pastille => ! $active])>
                            <x-armoire-icone class="size-6" />
                        </span>
                        <span class="min-w-0 flex-1">
                            <span @class(['block truncate font-bold', 'text-[#fff]' => $active, 'text-[#0d1b6e] dark:text-[#fff]' => ! $active])>{{ $item->nom }}</span>
                            <span @class(['block truncate text-xs', 'text-[#fff]/85' => $active, 'text-brand-text-secondary' => ! $active])>{{ $item->salle ?: __('Salle non précisée') }}</span>
                        </span>
                        @if ($trouves)
                            <span class="rounded-full bg-amber-400 px-2 text-xs font-semibold text-zinc-900" title="{{ __('Dossiers trouvés') }}">{{ $trouves }}</span>
                        @endif
                        <span @class(['flex size-9 shrink-0 items-center justify-center rounded-full text-sm font-bold', 'bg-[#0a3ec4] text-[#fff]' => $active, 'bg-[#f7efe0] text-[#111] dark:bg-zinc-800 dark:text-[#fff]' => ! $active]) title="{{ __('Nombre de dossiers') }}">{{ $item->dossiers->count() }}</span>
                        <flux:icon.chevron-right variant="mini" class="shrink-0" />
                    </button>
                @endforeach
            </nav>
        @endif

        <div class="min-w-0">
            @if ($this->armoires->isEmpty())
                <div class="rounded-2xl border border-dashed border-brand-border p-10 text-center">
                    <flux:icon.archive-box class="mx-auto size-10 text-zinc-400" />
                    <flux:heading class="mt-3">{{ $this->proprietaireId === auth()->id() ? __('Vous n\'avez pas encore d\'armoire') : __(':nom n\'a pas encore d\'armoire', ['nom' => $this->proprietaire?->name]) }}</flux:heading>
                    <flux:text class="mt-1">{{ $this->peutCreer ? __('1. Créez l\'armoire comme au bureau.  2. Cliquez sur « + » d\'une étagère pour y poser un dossier.  3. Cliquez sur le dossier pour voir ses fichiers.') : __('Votre compte ne permet pas de créer une armoire : demandez-le à votre administrateur.') }}</flux:text>
                    @if ($this->peutCreer)
                        <flux:button class="mt-4" variant="primary" icon="plus" wire:click="ouvrirArmoire">{{ $this->proprietaireId === auth()->id() ? __('Créer ma première armoire') : __('Créer une armoire pour :nom', ['nom' => $this->proprietaire?->name]) }}</flux:button>
                    @endif
                </div>
            @endif

            @php
                $armoire = $this->armoireOuverte;
            @endphp
            @if ($armoire)
                <article wire:key="armoire-{{ $armoire->id }}" class="min-w-0 rounded-2xl border-[3px] border-[#0c1f6e] bg-[#0c1f6e] shadow-xl shadow-blue-900/30">
                    <header class="flex flex-wrap items-center gap-3 rounded-t-xl bg-linear-to-r from-[#081552] via-[#0c1f6e] to-[#10309a] px-3 py-3 text-[#fff]">
                        <span class="flex size-14 shrink-0 items-center justify-center rounded-xl bg-[#1c3b9c]">
                            <x-armoire-icone class="size-8" />
                        </span>
                        <div class="min-w-0 flex-1 basis-40">
                            <h2 class="truncate text-2xl font-bold text-[#fff]">{{ $armoire->nom }}</h2>
                            <p class="flex items-center gap-1 text-sm text-[#fff]">
                                <flux:icon.map-pin variant="micro" class="shrink-0" /> <span class="truncate">{{ $armoire->salle ?: __('Salle non précisée') }}</span>
                            </p>
                        </div>
                        <div class="flex flex-wrap items-center gap-3">
                            @if ($this->peutCreer || $this->aRanger->isNotEmpty())
                                <flux:dropdown position="bottom" align="end">
                                    <button type="button" class="flex cursor-pointer items-center gap-2 rounded-xl bg-[#0b4cf0] px-4 py-2.5 text-sm font-semibold text-[#fff] hover:bg-[#2a66f5]">
                                        <flux:icon.plus class="size-5" /> {{ __('Ajouter') }} <flux:icon.chevron-down variant="micro" />
                                    </button>
                                    <flux:menu>
                                        <flux:menu.item icon="book-open" wire:click="ouvrirRangement({{ $armoire->id }}, 1, 1, 'classeur')">{{ __('Un classeur') }}</flux:menu.item>
                                        <flux:menu.item icon="folder" wire:click="ouvrirRangement({{ $armoire->id }}, 1, 1, 'suspendu')">{{ __('Un dossier suspendu') }}</flux:menu.item>
                                        <flux:menu.item icon="archive-box" wire:click="ouvrirRangement({{ $armoire->id }}, 1, 1, 'boite')">{{ __('Une boîte d\'archives') }}</flux:menu.item>
                                    </flux:menu>
                                </flux:dropdown>
                            @endif
                            @if ($this->peutModifier($armoire))
                                <span class="hidden h-9 w-px bg-[#fff]/25 sm:block"></span>
                                <button type="button" wire:click="ouvrirArmoire({{ $armoire->id }})" class="flex cursor-pointer items-center gap-2 rounded-xl bg-[#1c3b9c] px-4 py-2.5 text-sm font-semibold text-[#fff] hover:bg-[#2a4db5]">
                                    <flux:icon.pencil variant="mini" /> {{ __('Modifier') }}
                                </button>
                                <button type="button" wire:click="supprimerArmoire({{ $armoire->id }})" wire:confirm="{{ __('Supprimer cette armoire ? Ses dossiers ne sont pas supprimés : ils redeviennent à ranger.') }}"
                                    class="flex cursor-pointer items-center gap-2 rounded-xl bg-[#7a1f4e] px-4 py-2.5 text-sm font-semibold text-[#fff] hover:bg-[#962660]">
                                    <flux:icon.trash variant="mini" /> {{ __('Supprimer') }}
                                </button>
                            @endif
                        </div>
                    </header>

                    {{-- Intérieur de l'armoire en relief : étagères de haut en bas, compartiments de gauche à droite. --}}
                    <div data-sans-squelette class="overflow-x-auto rounded-b-xl border-[6px] border-t-[5px] border-[#dfe2e7] bg-[#dfe2e7]">
                        {{-- Toutes les étagères ont la même largeur : celle de la plus remplie (w-max), au moins la largeur de la page.
                             L'ancien « min-width » en ligne écrasait min-w-fit : seule l'étagère pleine s'élargissait (2026-12-03). --}}
                        <div class="w-max" style="min-width: max(100%, {{ $armoire->nombre_colonnes > 1 ? $armoire->nombre_colonnes * 9 : 0 }}rem)">
                            @for ($etagere = 1; $etagere <= $armoire->nombre_etageres; $etagere++)
                                <div wire:key="etagere-{{ $armoire->id }}-{{ $etagere }}">
                                    <div class="flex">
                                        @for ($colonne = 1; $colonne <= $armoire->nombre_colonnes; $colonne++)
                                            {{-- Un compartiment vu en profondeur : fond, plafond, parois et plancher. --}}
                                            <div wire:key="case-{{ $armoire->id }}-{{ $etagere }}-{{ $colonne }}" @class([
                                                'armoire-fond group relative flex min-h-30 flex-1 basis-0 items-end gap-x-[3px] pt-4 pr-5 pb-[6px] pl-5',
                                                'pl-14' => $colonne === 1,
                                                'border-l-[10px] border-[#dfe2e7]' => $colonne > 1,
                                            ])>
                                                <span class="armoire-plafond pointer-events-none absolute inset-x-0 top-0 h-3.5" aria-hidden="true"></span>
                                                <span class="armoire-paroi-gauche pointer-events-none absolute inset-y-0 left-0 w-4" aria-hidden="true"></span>
                                                <span class="armoire-paroi-droite pointer-events-none absolute inset-y-0 right-0 w-4" aria-hidden="true"></span>
                                                <span class="armoire-plancher pointer-events-none absolute inset-x-0 bottom-0 h-3" aria-hidden="true"></span>

                                                {{-- Numéro de l'étagère, posé sur le bord gauche. --}}
                                                @if ($colonne === 1)
                                                    <span class="absolute top-1/2 left-1.5 flex h-12 w-8 -translate-y-1/2 items-center justify-center rounded-lg bg-[#0c1f6e] text-base font-bold text-[#fff] shadow-[2px_3px_5px_rgb(0_0_0/0.35)]" title="{{ __('Étagère') }} {{ $etagere }}">{{ $etagere }}</span>
                                                @endif

                                                @foreach ($armoire->dossiers->where('etagere', $etagere)->where('colonne', $colonne) as $dossier)
                                                    <x-armoire-objet wire:key="objet-{{ $dossier->id }}" :dossier="$dossier"
                                                        :accessible="isset($this->accessibles[$dossier->id])"
                                                        :trouve="$this->resultats->contains(fn ($r) => $r['dossier']->id === $dossier->id)"
                                                        :choisi="$dossierId === $dossier->id" />
                                                @endforeach

                                                {{-- Le « + » suit le dernier dossier de l'étagère et n'apparaît qu'au survol, pour garder l'armoire telle qu'au bureau. --}}
                                                @if ($this->peutCreer || $this->aRanger->isNotEmpty())
                                                    <button type="button" wire:click="ouvrirRangement({{ $armoire->id }}, {{ $etagere }}, {{ $colonne }})"
                                                        class="relative ml-1.5 flex h-24 w-8 shrink-0 cursor-pointer items-center justify-center rounded-md border-2 border-dashed border-[#5f6775] bg-[#fff]/60 text-[#3f4652] opacity-0 transition group-hover:opacity-100 hover:border-[#0b4cf0] hover:text-[#0b4cf0] focus-visible:opacity-100"
                                                        title="{{ __('Ranger un dossier ici') }}" aria-label="{{ __('Ranger un dossier ici') }}">
                                                        <flux:icon.plus class="size-4" />
                                                    </button>
                                                @endif
                                            </div>
                                        @endfor
                                    </div>
                                    {{-- Chant avant de l'étagère. --}}
                                    <div class="armoire-chant h-3 shadow-[0_2px_3px_rgb(0_0_0/0.25)]"></div>
                                </div>
                            @endfor
                        </div>
                    </div>
                </article>
            @endif

            @if ($this->aRanger->isNotEmpty())
                <div class="mt-6 rounded-2xl border border-brand-border bg-white p-4 dark:border-zinc-800 dark:bg-zinc-900">
                    <flux:heading>{{ __('Dossiers à ranger') }} ({{ $this->aRanger->count() }})</flux:heading>
                    <div class="mt-3 flex flex-wrap gap-2">
                        @foreach ($this->aRanger as $dossier)
                            <button type="button" wire:key="a-ranger-{{ $dossier->id }}" wire:click="choisir({{ $dossier->id }})"
                                class="cursor-pointer rounded-lg border border-brand-border px-3 py-1.5 text-sm hover:border-brand-accent">{{ $dossier->nom }}</button>
                        @endforeach
                    </div>
                </div>
            @endif
        </div>

        @if ($this->selection)
            <aside class="self-start rounded-2xl lg:col-span-2 xl:sticky xl:top-20 xl:col-span-1 border border-brand-border bg-white p-5 dark:border-zinc-800 dark:bg-zinc-900">
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <flux:heading size="lg" class="break-words">{{ $this->selection->nom }}</flux:heading>
                        <flux:text class="mt-1 flex items-start gap-1.5 text-sm">
                            <flux:icon.map-pin class="mt-0.5 size-4 shrink-0 text-brand-accent" />
                            {{ $this->selection->emplacement() ?? __('Pas encore rangé dans une armoire') }}
                        </flux:text>
                    </div>
                    <flux:button size="sm" variant="ghost" icon="x-mark" wire:click="fermer" :aria-label="__('Fermer')" />
                </div>

                {{-- Place sur l'étagère, et flèches pour la changer comme on déplace un classeur dans l'armoire. --}}
                @if ($place = $this->placeSelection)
                    <div class="mt-3 flex items-center gap-2 rounded-xl bg-brand-surface-soft px-3 py-2 dark:bg-zinc-800">
                        <span class="flex size-7 shrink-0 items-center justify-center rounded-full bg-[#0c1f6e] text-xs font-bold text-[#fff]">{{ $place['rang'] }}</span>
                        <span class="min-w-0 flex-1 text-sm">{{ __('Place n° :n sur :total', ['n' => $place['rang'], 'total' => $place['total']]) }}</span>
                        @if ($this->selection->armoire?->utilisateur_id === $this->proprietaireId && $this->peutModifier($this->selection->armoire) && auth()->user()->can('update', $this->selection))
                            <flux:button size="sm" variant="outline" icon="chevron-left" wire:click="deplacer(-1)" :disabled="$place['rang'] <= 1"
                                :aria-label="__('Une place plus à gauche')" :tooltip="__('Une place plus à gauche')" />
                            <flux:button size="sm" variant="outline" icon="chevron-right" wire:click="deplacer(1)" :disabled="$place['rang'] >= $place['total']"
                                :aria-label="__('Une place plus à droite')" :tooltip="__('Une place plus à droite')" />
                        @endif
                    </div>
                @endif

                <div class="mt-3 flex flex-wrap gap-2">
                    <flux:button size="sm" variant="outline" icon="folder-open" :href="route('dossiers-classement.index', ['dossierId' => $this->selection->id])" wire:navigate>{{ __('Ouvrir le dossier') }}</flux:button>
                    @can('update', $this->selection)
                        @if ($this->selection->armoire_id)
                            <flux:button size="sm" variant="ghost" icon="arrow-up-tray" wire:click="retirer({{ $this->selection->id }})">{{ __('Retirer de l\'armoire') }}</flux:button>
                        @endif
                    @endcan
                </div>

                @can('update', $this->selection)
                    <div class="mt-4">
                        <p class="mb-2 text-xs text-brand-text-secondary">{{ __('Couleur du classeur') }}</p>
                        <div class="flex flex-wrap gap-2">
                            @foreach (\App\Models\DossierClassement::COULEURS as $cle => [$libelle])
                                <button type="button" wire:key="couleur-{{ $cle }}" wire:click="colorer('{{ $cle }}')" class="cursor-pointer rounded-full" title="{{ __($libelle) }}" aria-label="{{ __($libelle) }}"
                                    aria-pressed="{{ $this->selection->couleurAffichee() === $cle ? 'true' : 'false' }}">
                                    <x-armoire-teinte :couleur="$cle" @class(['size-6!', 'outline-2 outline-offset-2 outline-brand-blue' => $this->selection->couleurAffichee() === $cle]) />
                                </button>
                            @endforeach
                        </div>
                    </div>
                @endcan

                @can('update', $this->selection)
                    @if (! $this->selection->armoire_id && $this->armoires->isNotEmpty())
                        <form wire:submit="rangerSelection" class="mt-4 space-y-3 rounded-xl border border-brand-border p-3 dark:border-zinc-700">
                            <flux:select wire:model="armoireChoisie" :label="__('Armoire')">
                                <flux:select.option value="">{{ __('Choisir une armoire') }}</flux:select.option>
                                @foreach ($this->armoires as $armoire)
                                    <flux:select.option value="{{ $armoire->id }}">{{ $armoire->nom }}</flux:select.option>
                                @endforeach
                            </flux:select>
                            <flux:input wire:model="etagereChoisie" type="number" min="1" :max="\App\Models\Armoire::ETAGERES_MAX" :label="__('Étagère')" />
                            @if ($this->armoires->contains(fn ($a) => $a->nombre_colonnes > 1))
                                <flux:input wire:model="colonneChoisie" type="number" min="1" :max="\App\Models\Armoire::COLONNES_MAX" :label="__('Compartiment (de gauche à droite)')" />
                            @endif
                            <flux:button type="submit" size="sm" variant="primary" icon="check">{{ __('Ranger dans cette armoire') }}</flux:button>
                        </form>
                    @endif
                @endcan

                <flux:heading class="mt-5">{{ __('Fichiers du dossier') }} ({{ $this->fichiers->count() }})</flux:heading>
                <ul class="mt-2 max-h-[55vh] divide-y divide-brand-border overflow-y-auto dark:divide-zinc-800">
                    @forelse ($this->fichiers as $courrier)
                        <li wire:key="fichier-{{ $courrier->id }}">
                            <a href="{{ route('courriers.show', $courrier->id) }}" wire:navigate class="flex items-start gap-3 rounded-lg px-1 py-2.5 hover:bg-brand-surface-soft">
                                <flux:icon.document-text class="mt-0.5 size-5 shrink-0 text-brand-accent" />
                                <span class="min-w-0">
                                    <span class="block text-sm font-semibold">{{ $courrier->numero_reference }}</span>
                                    <span class="block truncate text-sm">{{ $courrier->objet }}</span>
                                    <span class="block text-xs text-brand-text-secondary">{{ $courrier->date_mouvement?->format('d/m/Y') }}@if ($courrier->pieces_jointes_count) · {{ $courrier->pieces_jointes_count }} {{ __('pièce(s) jointe(s)') }}@endif</span>
                                </span>
                            </a>
                        </li>
                    @empty
                        <li class="py-3 text-sm text-brand-text-secondary">{{ __('Aucun courrier dans ce dossier.') }}</li>
                    @endforelse
                </ul>
            </aside>
        @endif
    </div>

    <flux:modal name="armoire" class="w-full max-w-md">
        <form wire:submit="enregistrerArmoire" class="space-y-5">
            <flux:heading size="lg">{{ $armoireId ? __('Modifier l\'armoire') : __('Nouvelle armoire') }}</flux:heading>
            @if ($this->proprietaireId !== auth()->id())
                <flux:text class="-mt-3">{{ __('Armoire de :nom', ['nom' => $this->proprietaire?->name]) }}</flux:text>
            @endif
            <flux:input wire:model="nom" :label="__('Nom')" :placeholder="__('Armoire A')" />
            <flux:input wire:model="salle" :label="__('Salle ou bureau (facultatif)')" :placeholder="__('Salle des archives')" />
            <flux:input wire:model="nombreEtageres" type="number" min="1" :max="\App\Models\Armoire::ETAGERES_MAX" :label="__('Nombre d\'étagères')" />
            <flux:input wire:model="nombreColonnes" type="number" min="1" :max="\App\Models\Armoire::COLONNES_MAX" :label="__('Compartiments côte à côte')"
                :description="__('1 : armoire simple · 2 : avec une séparation au milieu · 3 à 6 : armoire large.')" />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">{{ __('Annuler') }}</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">{{ __('Enregistrer') }}</flux:button>
            </div>
        </form>
    </flux:modal>

    <flux:modal name="rangement" class="w-full max-w-md">
        <form wire:submit="ranger" class="space-y-5">
            <flux:heading size="lg">{{ __('Ranger un dossier') }}</flux:heading>
            @php
                $cible = $this->armoires->firstWhere('id', $armoireCibleId);
            @endphp
            @if ($cible)
                <div wire:key="place-{{ $cible->id }}" @class(['grid gap-3', 'sm:grid-cols-2' => $cible->nombre_colonnes > 1])>
                    <flux:select wire:model="etagereCible" :label="__('Étagère')">
                        @for ($n = 1; $n <= $cible->nombre_etageres; $n++)
                            <flux:select.option value="{{ $n }}">{{ __('Étagère') }} {{ $n }}</flux:select.option>
                        @endfor
                    </flux:select>
                    @if ($cible->nombre_colonnes > 1)
                        <flux:select wire:model="colonneCible" :label="__('Compartiment')">
                            @for ($n = 1; $n <= $cible->nombre_colonnes; $n++)
                                <flux:select.option value="{{ $n }}">{{ __($cible->nomCompartiment($n)) }}</flux:select.option>
                            @endfor
                        </flux:select>
                    @endif
                </div>
            @endif
            @if ($this->aRanger->isNotEmpty())
                <flux:select wire:model="dossierARangerId" :label="__('Un dossier existant')">
                    <flux:select.option value="">{{ __('Choisir un dossier') }}</flux:select.option>
                    @foreach ($this->aRanger as $dossier)
                        <flux:select.option value="{{ $dossier->id }}">{{ $dossier->nom }}</flux:select.option>
                    @endforeach
                </flux:select>
            @endif
            @can('create', \App\Models\DossierClassement::class)
                <flux:input wire:model="nouveauDossier" :label="$this->aRanger->isNotEmpty() ? __('ou un nouveau dossier') : __('Nom du nouveau dossier')" :placeholder="__('Sinistres 2026')" />
            @endcan
            <flux:error name="dossierARangerId" />
            <flux:select wire:model="support" :label="__('Sous quelle forme')">
                @foreach (\App\Models\DossierClassement::SUPPORTS as $cle => $libelle)
                    <flux:select.option value="{{ $cle }}">{{ __($libelle) }}</flux:select.option>
                @endforeach
            </flux:select>
            <fieldset>
                <legend class="mb-2 text-sm font-medium">{{ __('Couleur') }}</legend>
                <div class="flex flex-wrap gap-2.5">
                    @foreach (\App\Models\DossierClassement::COULEURS as $cle => [$libelle])
                        <label class="cursor-pointer" title="{{ __($libelle) }}">
                            <input type="radio" wire:model="couleur" value="{{ $cle }}" class="peer sr-only" aria-label="{{ __($libelle) }}">
                            <x-armoire-teinte :couleur="$cle" class="peer-checked:outline-3 peer-checked:outline-offset-2 peer-checked:outline-brand-blue peer-focus-visible:outline-2" />
                        </label>
                    @endforeach
                </div>
            </fieldset>
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">{{ __('Annuler') }}</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary" icon="check">{{ __('Ranger') }}</flux:button>
            </div>
        </form>
    </flux:modal>
</section>
