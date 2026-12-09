{{-- Affiche l'organigramme : arbre à gauche, contenu de l'entité au centre et détails à droite. --}}
<section class="w-full">
    <flux:breadcrumbs>
        <flux:breadcrumbs.item href="{{ route('dashboard') }}" icon="home" wire:navigate></flux:breadcrumbs.item>
        <flux:breadcrumbs.item>{{ __('Administration') }}</flux:breadcrumbs.item>
        <flux:breadcrumbs.item>{{ __('Organisation') }}</flux:breadcrumbs.item>
    </flux:breadcrumbs>

    <div class="mt-3 flex flex-wrap items-start justify-between gap-4">
        <div class="flex items-center gap-3">
            <div class="flex size-11 shrink-0 items-center justify-center rounded-full bg-brand-navy text-white">
                <flux:icon.building-office-2 class="size-5" />
            </div>
            <div>
                <flux:heading level="1">{{ __('Organisation') }}</flux:heading>
                <flux:subheading>{{ __('Gérez la structure organisationnelle : sites, départements, services et sous-services.') }}</flux:subheading>
            </div>
        </div>

        @can('create', App\Models\OrganizationUnit::class)
            <flux:button variant="primary" icon="plus" wire:click="ouvrirCreation">
                {{ __('Ajouter un élément') }}
            </flux:button>
        @endcan
    </div>

    {{-- Recherche globale et filtres --}}
    <div class="mt-6 rounded-2xl border border-brand-border bg-white p-4 shadow-sm dark:border-zinc-700 dark:bg-zinc-900">
        <flux:input wire:model.live.debounce.300ms="recherche" icon="magnifying-glass" :placeholder="__('Rechercher dans l\'organisation… (nom, code, utilisateur)')" />

        <div class="mt-4 grid gap-4 sm:grid-cols-2">
            <flux:select wire:model.live="filtreType" :label="__('Type')">
                <flux:select.option value="">{{ __('Tous les types') }}</flux:select.option>
                <flux:select.option value="{{ App\Models\OrganizationUnit::TYPE_SITE }}">{{ __('Sites') }}</flux:select.option>
                <flux:select.option value="{{ App\Models\OrganizationUnit::TYPE_DIRECTION }}">{{ __('Directions') }}</flux:select.option>
                <flux:select.option value="{{ App\Models\OrganizationUnit::TYPE_DEPARTMENT }}">{{ __('Départements') }}</flux:select.option>
                <flux:select.option value="{{ App\Models\OrganizationUnit::TYPE_SERVICE }}">{{ __('Services') }}</flux:select.option>
                <flux:select.option value="{{ App\Models\OrganizationUnit::TYPE_SUB_SERVICE }}">{{ __('Sous-services') }}</flux:select.option>
            </flux:select>
            <flux:select wire:model.live="filtreStatut" :label="__('Statut')">
                <flux:select.option value="">{{ __('Tous les status') }}</flux:select.option>
                <flux:select.option value="{{ App\Models\OrganizationUnit::STATUT_ACTIF }}">{{ __('Actifs') }}</flux:select.option>
                <flux:select.option value="{{ App\Models\OrganizationUnit::STATUT_INACTIF }}">{{ __('Inactifs') }}</flux:select.option>
            </flux:select>
        </div>
    </div>

    {{-- Affiche les résultats de recherche à la place de l'arbre tant qu'une recherche est active. --}}
    @if (trim($recherche) !== '')
        <div class="mt-6 rounded-2xl border border-brand-border bg-white shadow-sm dark:border-zinc-700 dark:bg-zinc-900">
            <div class="border-b border-brand-border p-4 dark:border-zinc-700">
                <flux:heading level="2" class="text-base">{{ __(':n résultat(s) pour ":recherche"', ['n' => $this->resultatsRecherche->count(), 'recherche' => $recherche]) }}</flux:heading>
            </div>
            <ul class="divide-y divide-brand-border dark:divide-zinc-700">
                @forelse ($this->resultatsRecherche as $resultat)
                    <li wire:key="resultat-{{ $resultat['noeud']->id }}" class="flex cursor-pointer items-center justify-between gap-2 p-4 hover:bg-zinc-50 dark:hover:bg-zinc-800/60" wire:click="$set('recherche', ''); selectionnerNoeud({{ $resultat['noeud']->id }})">
                        <div class="min-w-0">
                            <div class="font-medium">{{ $resultat['noeud']->name }}</div>
                            <div class="truncate text-xs text-zinc-500">{{ $resultat['chemin'] }}</div>
                        </div>
                        <flux:icon.chevron-right class="size-4 shrink-0 text-zinc-400" />
                    </li>
                @empty
                    <li class="p-6 text-center text-sm text-zinc-500">{{ __('Aucun résultat.') }}</li>
                @endforelse
            </ul>
        </div>
    @else
        <div class="mt-6 grid gap-6 lg:grid-cols-[280px_minmax(0,1fr)_360px]">
            {{-- ===== Colonne de gauche : arborescence ===== --}}
            <div class="sticky top-20 self-start space-y-3">
                <div class="rounded-2xl border border-brand-border bg-white p-3 shadow-sm dark:border-zinc-700 dark:bg-zinc-900">
                    <div class="mb-2 flex items-center justify-between px-1">
                        <flux:text class="text-xs font-medium uppercase text-zinc-500">{{ __('Structure de l\'organisation') }}</flux:text>
                    </div>

                    <nav class="space-y-[2px]">
                        {{-- Ne déplie qu'un site à la fois, comme aux niveaux plus bas. --}}
                        <ui-disclosure-group exclusive>
                            @foreach ($this->arbre as $racine)
                                <x-organization-tree-node :noeud="$racine" :noeud-id-selectionne="$noeudId" :tous-les-noeuds="$this->tousLesNoeuds" wire:key="unite-racine-{{ $racine['noeud']->id }}" />
                            @endforeach
                        </ui-disclosure-group>

                        @if (count($this->arbre) === 0)
                            <flux:text class="px-2 py-3 text-xs text-zinc-400">{{ __('Aucune entité pour l\'instant.') }}</flux:text>
                        @endif
                    </nav>
                </div>
            </div>

            {{-- ===== Colonne centrale : contenu de l'entité sélectionnée ===== --}}
            <div class="space-y-4">
                @if ($this->noeudSelectionne)
                    @php($unite = $this->noeudSelectionne)
                    <div class="rounded-2xl border border-brand-border bg-white p-4 shadow-sm dark:border-zinc-700 dark:bg-zinc-900">
                        <div class="flex items-start justify-between gap-2">
                            <div>
                                <div class="flex items-center gap-2">
                                    <flux:heading level="2">{{ $unite->name }}</flux:heading>
                                    <span class="rounded-full bg-brand-accent-pale px-2 py-0.5 text-xs font-medium text-brand-accent">
                                        {{ match ($unite->type) {
                                            App\Models\OrganizationUnit::TYPE_COMPANY => __('Entreprise'),
                                            App\Models\OrganizationUnit::TYPE_SITE => __('Site / Agence'),
                                            App\Models\OrganizationUnit::TYPE_DIRECTION => __('Direction'),
                                            App\Models\OrganizationUnit::TYPE_DEPARTMENT => __('Département'),
                                            App\Models\OrganizationUnit::TYPE_SUB_SERVICE => __('Sous-service'),
                                            default => __('Service'),
                                        } }}
                                    </span>
                                </div>
                                <flux:text class="mt-1 text-xs text-zinc-500">{{ $unite->cheminComplet($this->tousLesNoeuds) }}</flux:text>
                            </div>
                            @can('update', $unite)
                                <flux:button size="sm" variant="outline" icon="pencil-square" wire:click="ouvrirModification({{ $unite->id }})">{{ __('Modifier') }}</flux:button>
                            @endcan
                        </div>

                        {{-- Onglets de l'entité sélectionnée --}}
                        <div class="mt-4 flex gap-4 border-b border-brand-border text-sm dark:border-zinc-700">
                            @foreach (['utilisateurs' => __('Utilisateurs'), 'responsable' => $unite->titreDuChef(), 'informations' => __('Informations'), 'parametres' => __('Paramètres')] as $cle => $libelle)
                                <button type="button" wire:click="$set('ongletDetail', '{{ $cle }}')" class="border-b-2 pb-2 {{ $ongletDetail === $cle ? 'border-brand-accent font-medium text-brand-accent' : 'border-transparent text-zinc-500 hover:text-zinc-700' }}">
                                    {{ $libelle }}
                                </button>
                            @endforeach
                        </div>

                        <div class="mt-4">
                            @if ($ongletDetail === 'utilisateurs')
                                @can('manageUsers', $unite)
                                    <div class="mb-4 flex flex-wrap items-end gap-2 rounded-xl bg-brand-accent-soft p-3 dark:bg-zinc-800">
                                        <flux:select wire:model="utilisateurAAjouterId" size="sm" :label="__('Rattacher un utilisateur')">
                                            <flux:select.option value="">{{ __('Choisir un utilisateur') }}</flux:select.option>
                                            @foreach ($this->utilisateursDisponiblesPourAjout as $u)
                                                <flux:select.option value="{{ $u->id }}">{{ $u->name }}</flux:select.option>
                                            @endforeach
                                        </flux:select>
                                        <flux:input wire:model="roleUtilisateurAAjouter" size="sm" :label="__('Fonction / rôle')" placeholder="{{ __('ex. Collaborateur') }}" class="max-w-xs" />
                                        <flux:button size="sm" variant="primary" wire:click="ajouterUtilisateur">{{ __('Rattacher') }}</flux:button>
                                    </div>
                                    @error('utilisateurAAjouterId') <flux:text class="mb-2 text-sm text-brand-danger">{{ $message }}</flux:text> @enderror
                                @endcan

                                {{-- Met le tableau au même format que « Tous les courriers ». --}}
                                <div class="@container overflow-x-auto rounded-xl border border-brand-border bg-white dark:bg-transparent dark:border-zinc-700">
                                    <table class="w-full text-sm">
                                        <thead class="border-b border-brand-border bg-brand-surface-soft text-left text-xs font-semibold uppercase tracking-wide text-zinc-500 dark:border-zinc-400 dark:text-zinc-400">
                                            <tr>
                                                <th class="py-3 pr-3 @min-[60rem]:pr-5 pl-4">{{ __('Nom') }}</th>
                                                <th class="py-3 pr-3 @min-[60rem]:pr-5">{{ __('Fonction') }}</th>
                                                <th class="w-px py-3 pr-3 @min-[60rem]:pr-5">{{ __('Statut') }}</th>
                                                <th class="relative w-px py-3 pr-4"><span class="sr-only">{{ __('Actions') }}</span></th>
                                            </tr>
                                        </thead>
                                        <tbody class="divide-y divide-zinc-200 dark:divide-zinc-700">
                                            @forelse ($this->utilisateursDuNoeud as $u)
                                                <tr wire:key="membre-{{ $u->id }}" class="hover:bg-zinc-50 dark:hover:bg-zinc-800">
                                                    <td class="w-[50%] min-w-28 py-4 pr-3 @min-[60rem]:pr-5 pl-4 font-medium">
                                                        <div class="w-0 min-w-full truncate" title="{{ $u->name }}">{{ $u->name }}</div>
                                                    </td>
                                                    <td class="w-[50%] min-w-28 py-4 pr-3 @min-[60rem]:pr-5 text-zinc-500">
                                                        @if ($membreFonctionEditionId === $u->id)
                                                            <form wire:submit="enregistrerFonction" class="flex items-center gap-1">
                                                                <flux:input wire:model="fonctionEdition" size="sm" placeholder="{{ __('ex. Collaborateur') }}" class="max-w-xs" autofocus />
                                                                <flux:button size="sm" type="submit" variant="primary" icon="check" square :aria-label="__('Enregistrer')" />
                                                                <flux:button size="sm" variant="ghost" icon="x-mark" square wire:click="annulerFonction" :aria-label="__('Annuler')" />
                                                            </form>
                                                            @error('fonctionEdition') <flux:text class="mt-1 text-xs text-brand-danger">{{ $message }}</flux:text> @enderror
                                                        @else
                                                            <div class="w-0 min-w-full truncate" title="{{ $u->pivot->role_in_unit ?? '-' }}">{{ $u->pivot->role_in_unit ?? '-' }}</div>
                                                        @endif
                                                    </td>
                                                    <td class="whitespace-nowrap py-4 pr-3 @min-[60rem]:pr-5">
                                                        <span class="inline-flex items-center gap-1.5 text-xs font-medium {{ $u->actif ? 'text-brand-success' : 'text-zinc-500' }}">
                                                            <span class="size-2 rounded-full {{ $u->actif ? 'bg-brand-success' : 'bg-zinc-400' }}"></span>
                                                            {{ $u->actif ? __('Actif') : __('Désactivé') }}
                                                        </span>
                                                    </td>
                                                    <td class="py-4 pr-4 text-center">
                                                        <flux:dropdown position="bottom" align="end">
                                                            <flux:button size="xs" variant="ghost" icon="ellipsis-horizontal" square :aria-label="__('Actions')" />
                                                            <flux:menu>
                                                                <flux:menu.item icon="user" :href="route('admin.utilisateurs', ['modifier' => $u->id])" wire:navigate>{{ __('Gérer cet utilisateur') }}</flux:menu.item>
                                                                @can('update', $unite)
                                                                    <flux:menu.item icon="star" wire:click="definirCommeResponsable({{ $u->id }})">{{ __('Définir comme :titre', ['titre' => mb_strtolower($unite->titreDuChef())]) }}</flux:menu.item>
                                                                @endcan
                                                                @can('manageUsers', $unite)
                                                                    <flux:menu.item icon="pencil-square" wire:click="modifierFonction({{ $u->id }})">{{ __('Modifier la fonction') }}</flux:menu.item>
                                                                    <flux:menu.separator />
                                                                    <flux:menu.item icon="x-mark" variant="danger" wire:click="retirerUtilisateur({{ $u->id }})" wire:confirm="{{ __('Retirer cet utilisateur de l\'unité ?') }}">{{ __('Retirer de l\'unité') }}</flux:menu.item>
                                                                @endcan
                                                            </flux:menu>
                                                        </flux:dropdown>
                                                    </td>
                                                </tr>
                                            @empty
                                                <tr><td colspan="4" class="p-6 text-center text-zinc-500">{{ __('Aucun utilisateur rattaché.') }}</td></tr>
                                            @endforelse
                                        </tbody>
                                    </table>
                                </div>
                                @if ($this->utilisateursDuNoeud)
                                    <div class="mt-3">{{ $this->utilisateursDuNoeud->links() }}</div>
                                @endif
                            @elseif ($ongletDetail === 'responsable')
                                <div class="flex items-center gap-3">
                                    <div class="flex size-10 items-center justify-center rounded-full bg-brand-accent-pale text-brand-accent">
                                        <flux:icon.user class="size-5" />
                                    </div>
                                    <div>
                                        <div class="font-medium">{{ $unite->responsable?->name ?? __('Aucun responsable défini') }}</div>
                                        <flux:text class="text-xs text-zinc-500">{{ $unite->responsable?->email ?? '-' }}</flux:text>
                                    </div>
                                </div>

                                {{-- Représentant du chef absent : il accepte, refuse et affecte avec les droits du chef pendant la période. --}}
                                @if ($unite->service_id)
                                    @php($enCours = $this->representations->first(fn ($r) => $r->etat() !== 'terminee'))
                                    <div class="mt-6 border-t border-brand-border pt-4 dark:border-zinc-700">
                                        <flux:heading size="sm">{{ __('Représentant pendant une absence') }}</flux:heading>
                                        <flux:text class="mt-1 text-xs text-zinc-500">{{ __('Pendant un congé ou une mission du :titre, son représentant accepte, refuse, affecte et transmet les courriers de l\'entité avec les mêmes droits, et reçoit ses notifications. Le :titre garde son accès.', ['titre' => mb_strtolower($unite->titreDuChef())]) }}</flux:text>

                                        @if ($enCours)
                                            <div class="mt-3 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-brand-border bg-brand-accent-soft p-3 dark:border-zinc-700 dark:bg-zinc-800">
                                                <div class="min-w-0">
                                                    <div class="flex items-center gap-2">
                                                        <span class="font-medium">{{ $enCours->representant?->name ?? '-' }}</span>
                                                        @if ($enCours->etat() === 'en_cours')
                                                            <flux:badge size="sm" color="green">{{ __('En cours') }}</flux:badge>
                                                        @else
                                                            <flux:badge size="sm" color="blue">{{ __('Programmée') }}</flux:badge>
                                                        @endif
                                                    </div>
                                                    <flux:text class="text-xs text-zinc-500">
                                                        {{ __('Du :debut', ['debut' => $enCours->debut_le->format('d/m/Y H:i')]) }}
                                                        {{ $enCours->fin_le ? __('au :fin', ['fin' => $enCours->fin_le->format('d/m/Y')]) : __('jusqu\'à nouvel ordre') }}
                                                        @if ($enCours->motif) - {{ $enCours->motif }} @endif
                                                    </flux:text>
                                                </div>
                                                @can('gererRepresentants', $unite)
                                                    <flux:button size="sm" variant="outline" icon="stop-circle" wire:click="terminerRepresentation({{ $enCours->id }})" wire:confirm="{{ __('Mettre fin à cette représentation maintenant ?') }}">{{ __('Mettre fin') }}</flux:button>
                                                @endcan
                                            </div>
                                        @endif

                                        @can('gererRepresentants', $unite)
                                            <form wire:submit="definirRepresentant" class="mt-3 grid gap-3 rounded-xl border border-dashed border-brand-border p-3 sm:grid-cols-2 dark:border-zinc-700">
                                                <flux:select wire:model="representantId" size="sm" :label="$enCours ? __('Remplacer par') : __('Représentant')" class="sm:col-span-2">
                                                    <flux:select.option value="">{{ __('Choisir une personne') }}</flux:select.option>
                                                    @foreach ($this->representantsPotentiels as $u)
                                                        @if ($u->id !== $unite->service?->responsable_id)
                                                            <flux:select.option value="{{ $u->id }}">{{ $u->name }}</flux:select.option>
                                                        @endif
                                                    @endforeach
                                                </flux:select>
                                                <flux:input type="date" wire:model="representationDebut" size="sm" :label="__('Début')" />
                                                <flux:input type="date" wire:model="representationFin" size="sm" :label="__('Fin (incluse, facultative)')" />
                                                <flux:input wire:model="representationMotif" size="sm" :label="__('Motif (facultatif)')" :placeholder="__('Congé annuel, mission…')" class="sm:col-span-2" />
                                                <div class="sm:col-span-2">
                                                    <flux:button type="submit" size="sm" variant="primary" icon="user-plus">{{ $enCours ? __('Remplacer le représentant') : __('Désigner le représentant') }}</flux:button>
                                                </div>
                                            </form>
                                        @endcan

                                        @if ($this->representations->isNotEmpty())
                                            <div class="mt-4">
                                                <flux:text class="text-xs font-medium uppercase text-zinc-500">{{ __('Historique') }}</flux:text>
                                                <ul class="mt-2 divide-y divide-brand-border text-sm dark:divide-zinc-700">
                                                    @foreach ($this->representations as $r)
                                                        <li wire:key="representation-{{ $r->id }}" class="py-2">
                                                            <div class="flex flex-wrap items-center gap-2">
                                                                <span class="font-medium">{{ $r->representant?->name ?? '-' }}</span>
                                                                @if ($r->titulaire)
                                                                    <span class="text-xs text-zinc-500">{{ __('pour :nom', ['nom' => $r->titulaire->name]) }}</span>
                                                                @endif
                                                                <flux:badge size="sm" :color="match ($r->etat()) { 'en_cours' => 'green', 'programmee' => 'blue', default => 'zinc' }">
                                                                    {{ match ($r->etat()) { 'en_cours' => __('En cours'), 'programmee' => __('Programmée'), default => __('Terminée') } }}
                                                                </flux:badge>
                                                            </div>
                                                            <div class="text-xs text-zinc-500">
                                                                {{ __('Du :debut', ['debut' => $r->debut_le->format('d/m/Y H:i')]) }}
                                                                {{ $r->finEffective() ? __('au :fin', ['fin' => $r->finEffective()->format('d/m/Y H:i')]) : __('jusqu\'à nouvel ordre') }}
                                                                @if ($r->motif) - {{ $r->motif }} @endif
                                                            </div>
                                                            <div class="text-xs text-zinc-400">
                                                                {{ __('Désigné par :nom le :date', ['nom' => $r->creePar?->name ?? '-', 'date' => $r->created_at->format('d/m/Y H:i')]) }}
                                                                @if ($r->termine_le)
                                                                    - {{ __('arrêté par :nom', ['nom' => $r->terminePar?->name ?? '-']) }}
                                                                @endif
                                                            </div>
                                                        </li>
                                                    @endforeach
                                                </ul>
                                            </div>
                                        @endif
                                    </div>
                                @endif
                            @elseif ($ongletDetail === 'informations')
                                <dl class="grid gap-4 sm:grid-cols-2 text-sm">
                                    <div><dt class="text-xs text-zinc-500">{{ __('Code') }}</dt><dd>{{ $unite->code ?? '-' }}</dd></div>
                                    <div><dt class="text-xs text-zinc-500">{{ __('Service réel lié') }}</dt><dd>{{ $unite->service?->nom ?? '-' }}</dd></div>
                                    <div class="sm:col-span-2"><dt class="text-xs text-zinc-500">{{ __('Description') }}</dt><dd>{{ $unite->description ?: '-' }}</dd></div>
                                    <div><dt class="text-xs text-zinc-500">{{ __('Créée le') }}</dt><dd>{{ $unite->created_at->format('d/m/Y') }}</dd></div>
                                    <div><dt class="text-xs text-zinc-500">{{ __('Modifiée le') }}</dt><dd>{{ $unite->updated_at->format('d/m/Y') }}</dd></div>
                                </dl>
                            @elseif ($ongletDetail === 'parametres')
                                <div class="flex items-center justify-between rounded-xl border border-brand-border bg-white dark:bg-transparent p-3 dark:border-zinc-700">
                                    <div>
                                        <div class="text-sm font-medium">{{ __('Statut de l\'entité') }}</div>
                                        <flux:text class="text-xs text-zinc-500">{{ __('Aucune suppression physique n\'est possible - seulement activer/désactiver.') }}</flux:text>
                                    </div>
                                    @can('deactivate', $unite)
                                        <flux:button size="sm" variant="{{ $unite->estActif() ? 'danger' : 'primary' }}" wire:click="basculerStatut({{ $unite->id }})">
                                            {{ $unite->estActif() ? __('Désactiver') : __('Activer') }}
                                        </flux:button>
                                    @endcan
                                </div>
                            @endif
                        </div>
                    </div>
                @else
                    <div class="rounded-2xl border border-brand-border bg-white p-10 text-center shadow-sm dark:border-zinc-700 dark:bg-zinc-900">
                        <flux:icon.building-office-2 class="mx-auto size-8 text-zinc-300" />
                        <flux:text class="mt-2 text-sm text-zinc-500">{{ __('Sélectionnez une entité dans l\'arborescence pour voir son contenu.') }}</flux:text>
                    </div>
                @endif
            </div>

            {{-- ===== Colonne de droite : détails de l'entité sélectionnée ===== --}}
            <div class="sticky top-20 self-start space-y-4">
                @if ($this->noeudSelectionne)
                    @php($unite = $this->noeudSelectionne)
                    <div class="rounded-2xl border border-brand-border bg-white p-4 shadow-sm dark:border-zinc-700 dark:bg-zinc-900">
                        <flux:text class="mb-2 text-xs font-medium uppercase text-zinc-500">{{ __('Détails de l\'élément sélectionné') }}</flux:text>
                        <div class="font-medium">{{ $unite->name }}</div>
                        <span class="mt-1 inline-flex items-center gap-1.5 text-xs font-medium {{ $unite->estActif() ? 'text-brand-success' : 'text-zinc-500' }}">
                            <span class="size-2 rounded-full {{ $unite->estActif() ? 'bg-brand-success' : 'bg-zinc-400' }}"></span>
                            {{ $unite->estActif() ? __('Actif') : __('Désactivé') }}
                        </span>

                        <dl class="mt-4 space-y-3 text-sm">
                            <div class="flex items-start gap-2">
                                <flux:icon.arrow-turn-up-left class="mt-0.5 size-4 shrink-0 text-zinc-400" />
                                <div class="min-w-0">
                                    <dt class="text-xs text-zinc-500">{{ __('Parent') }}</dt>
                                    <dd class="truncate">{{ $unite->parent?->name ?? '-' }}</dd>
                                </div>
                            </div>
                            <div class="flex items-start gap-2">
                                <flux:icon.user class="mt-0.5 size-4 shrink-0 text-zinc-400" />
                                <div class="min-w-0">
                                    <dt class="text-xs text-zinc-500">{{ $unite->titreDuChef() }}</dt>
                                    <dd class="truncate">{{ $unite->responsable?->name ?? '-' }}</dd>
                                </div>
                            </div>
                            @if ($representantActif = $unite->service?->representantActif())
                                <div class="flex items-start gap-2">
                                    <flux:icon.user-group class="mt-0.5 size-4 shrink-0 text-zinc-400" />
                                    <div class="min-w-0">
                                        <dt class="text-xs text-zinc-500">{{ __('Représentant (absence)') }}</dt>
                                        <dd class="truncate">{{ $representantActif->name }}</dd>
                                    </div>
                                </div>
                            @endif
                            <div class="flex items-start gap-2">
                                <flux:icon.document-text class="mt-0.5 size-4 shrink-0 text-zinc-400" />
                                <div class="min-w-0">
                                    <dt class="text-xs text-zinc-500">{{ __('Description') }}</dt>
                                    <dd class="truncate">{{ $unite->description ?: '-' }}</dd>
                                </div>
                            </div>
                        </dl>

                        <div class="mt-4 grid grid-cols-3 gap-2 rounded-xl bg-brand-accent-soft p-3 text-center dark:bg-zinc-800">
                            <div>
                                <div class="text-lg font-bold">{{ $unite->utilisateurs_count }}</div>
                                <flux:text class="text-xs text-zinc-500">{{ __('Utilisateurs') }}</flux:text>
                            </div>
                            <div>
                                <div class="text-lg font-bold">{{ $unite->responsable ? 1 : 0 }}</div>
                                <flux:text class="text-xs text-zinc-500">{{ $unite->titreDuChef() }}</flux:text>
                            </div>
                            <div>
                                <div class="text-lg font-bold">{{ $unite->enfants->where('type', App\Models\OrganizationUnit::TYPE_SUB_SERVICE)->count() }}</div>
                                <flux:text class="text-xs text-zinc-500">{{ __('Sous-services') }}</flux:text>
                            </div>
                        </div>

                        <div class="mt-4 flex gap-2">
                            @can('update', $unite)
                                <flux:button size="sm" variant="outline" icon="pencil-square" wire:click="ouvrirModification({{ $unite->id }})" class="flex-1">{{ __('Modifier') }}</flux:button>
                            @endcan
                            @can('deactivate', $unite)
                                <flux:button size="sm" variant="{{ $unite->estActif() ? 'danger' : 'primary' }}" wire:click="basculerStatut({{ $unite->id }})" class="flex-1">
                                    {{ $unite->estActif() ? __('Désactiver') : __('Activer') }}
                                </flux:button>
                            @endcan
                        </div>
                    </div>

                    <div class="rounded-2xl border border-brand-border bg-white p-4 shadow-sm dark:border-zinc-700 dark:bg-zinc-900">
                        <flux:text class="mb-2 text-xs font-medium uppercase text-zinc-500">{{ __('Actions rapides') }}</flux:text>
                        <div class="space-y-1">
                            @if ($unite->typeEnfantPropose())
                                @can('create', [App\Models\OrganizationUnit::class, $unite])
                                    <button type="button" wire:click="ouvrirCreation({{ $unite->id }})" class="flex w-full items-center justify-between rounded-lg px-2 py-2 text-left text-sm hover:bg-zinc-50 dark:hover:bg-zinc-800/60">
                                        <span class="flex items-center gap-2"><flux:icon.plus class="size-4 text-zinc-400" />{{ $unite->type === App\Models\OrganizationUnit::TYPE_SITE ? __('Ajouter une direction') : __('Ajouter une sous-entité') }}</span>
                                        <flux:icon.chevron-right class="size-4 text-zinc-400" />
                                    </button>
                                    {{-- Garde un bouton explicite pour une unité rattachée directement au site, sans direction. --}}
                                    @if ($unite->type === App\Models\OrganizationUnit::TYPE_SITE)
                                        <button type="button" wire:click="ouvrirCreation({{ $unite->id }}, '{{ App\Models\OrganizationUnit::TYPE_DEPARTMENT }}')" class="flex w-full items-center justify-between rounded-lg px-2 py-2 text-left text-sm hover:bg-zinc-50 dark:hover:bg-zinc-800/60">
                                            <span class="flex items-center gap-2"><flux:icon.plus class="size-4 text-zinc-400" />{{ __('Ajouter un département directement') }}</span>
                                            <flux:icon.chevron-right class="size-4 text-zinc-400" />
                                        </button>
                                    @endif
                                    {{-- Permet à un service de dépendre directement d'une direction ou du site. --}}
                                    @if (in_array($unite->type, [App\Models\OrganizationUnit::TYPE_SITE, App\Models\OrganizationUnit::TYPE_DIRECTION], true))
                                        <button type="button" wire:click="ouvrirCreation({{ $unite->id }}, '{{ App\Models\OrganizationUnit::TYPE_SERVICE }}')" class="flex w-full items-center justify-between rounded-lg px-2 py-2 text-left text-sm hover:bg-zinc-50 dark:hover:bg-zinc-800/60">
                                            <span class="flex items-center gap-2"><flux:icon.plus class="size-4 text-zinc-400" />{{ __('Ajouter un service directement') }}</span>
                                            <flux:icon.chevron-right class="size-4 text-zinc-400" />
                                        </button>
                                    @endif
                                @endcan
                            @endif
                            @can('update', $unite)
                                <button type="button" wire:click="ouvrirDeplacement({{ $unite->id }})" class="flex w-full items-center justify-between rounded-lg px-2 py-2 text-left text-sm hover:bg-zinc-50 dark:hover:bg-zinc-800/60">
                                    <span class="flex items-center gap-2"><flux:icon.arrows-right-left class="size-4 text-zinc-400" />{{ __('Déplacer') }}</span>
                                    <flux:icon.chevron-right class="size-4 text-zinc-400" />
                                </button>
                            @endcan
                        </div>
                    </div>
                @else
                    <div class="rounded-2xl border border-brand-border bg-white p-6 text-center shadow-sm dark:border-zinc-700 dark:bg-zinc-900">
                        <flux:icon.information-circle class="mx-auto size-8 text-zinc-300" />
                        <flux:text class="mt-2 text-sm text-zinc-500">{{ __('Sélectionnez une entité pour voir ses détails.') }}</flux:text>
                    </div>
                @endif
            </div>
        </div>
    @endif

    {{-- ===== Fenêtres « Ajouter ou modifier une entité », une par type ===== --}}
    <flux:modal name="organisation-form-site" class="w-full max-w-xl">
        <form wire:submit="enregistrerNoeud" class="space-y-6">
            <flux:heading level="2">{{ $noeudEnEditionId ? __('Modifier le site / l\'agence') : __('Ajouter un site / une agence') }}</flux:heading>
            <flux:text class="text-xs text-zinc-500">{{ __('Un site/agence physique - le niveau le plus haut, sans parent.') }}</flux:text>

            <x-organisation.champs-formulaire :titre-chef="App\Models\OrganizationUnit::titreChef(App\Models\OrganizationUnit::TYPE_SITE)" :responsables="$this->responsablesPotentiels" :services-reels="$this->servicesReels" />

            <div class="flex justify-end gap-2 border-t border-brand-border pt-4 dark:border-zinc-700">
                <flux:modal.close><flux:button variant="ghost">{{ __('Annuler') }}</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary" icon="check">{{ $noeudEnEditionId ? __('Enregistrer') : __('Créer') }}</flux:button>
            </div>
        </form>
    </flux:modal>

    <flux:modal name="organisation-form-direction" class="w-full max-w-xl">
        <form wire:submit="enregistrerNoeud" class="space-y-6">
            <flux:heading level="2">{{ $noeudEnEditionId ? __('Modifier la direction') : __('Ajouter une direction') }}</flux:heading>
            {{-- Donne à une direction son service réel, comme à un département, car elle reçoit du courrier. --}}
            <flux:text class="text-xs text-zinc-500">{{ __('Une Direction - regroupe plusieurs Départements ; son responsable peut recevoir un courrier et le transmettre à l\'un d\'eux.') }}</flux:text>

            <x-organisation.champs-formulaire avec-service-pont :titre-chef="App\Models\OrganizationUnit::titreChef(App\Models\OrganizationUnit::TYPE_DIRECTION)" :responsables="$this->responsablesPotentiels" :services-reels="$this->servicesReels" />

            <div class="flex justify-end gap-2 border-t border-brand-border pt-4 dark:border-zinc-700">
                <flux:modal.close><flux:button variant="ghost">{{ __('Annuler') }}</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary" icon="check">{{ $noeudEnEditionId ? __('Enregistrer') : __('Créer') }}</flux:button>
            </div>
        </form>
    </flux:modal>

    <flux:modal name="organisation-form-department" class="w-full max-w-xl">
        <form wire:submit="enregistrerNoeud" class="space-y-6">
            <flux:heading level="2">{{ $noeudEnEditionId ? __('Modifier le département') : __('Ajouter un département') }}</flux:heading>
            <flux:text class="text-xs text-zinc-500">{{ __('Un département/direction - peut recevoir les courriers directement, ou contenir des Services.') }}</flux:text>

            <x-organisation.champs-formulaire avec-service-pont :titre-chef="App\Models\OrganizationUnit::titreChef(App\Models\OrganizationUnit::TYPE_DEPARTMENT)" :responsables="$this->responsablesPotentiels" :services-reels="$this->servicesReels" />

            <div class="flex justify-end gap-2 border-t border-brand-border pt-4 dark:border-zinc-700">
                <flux:modal.close><flux:button variant="ghost">{{ __('Annuler') }}</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary" icon="check">{{ $noeudEnEditionId ? __('Enregistrer') : __('Créer') }}</flux:button>
            </div>
        </form>
    </flux:modal>

    <flux:modal name="organisation-form-service" class="w-full max-w-xl">
        <form wire:submit="enregistrerNoeud" class="space-y-6">
            <flux:heading level="2">{{ $noeudEnEditionId ? __('Modifier le service / l\'unité') : __('Ajouter un service / une unité') }}</flux:heading>
            <flux:text class="text-xs text-zinc-500">{{ __('Un service/unité - rattaché à un département, ou directement à une direction ou au site ; peut lui-même contenir des Sous-services.') }}</flux:text>

            <x-organisation.champs-formulaire avec-service-pont creation-auto :titre-chef="App\Models\OrganizationUnit::titreChef(App\Models\OrganizationUnit::TYPE_SERVICE)" :responsables="$this->responsablesPotentiels" :services-reels="$this->servicesReels" />

            <div class="flex justify-end gap-2 border-t border-brand-border pt-4 dark:border-zinc-700">
                <flux:modal.close><flux:button variant="ghost">{{ __('Annuler') }}</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary" icon="check">{{ $noeudEnEditionId ? __('Enregistrer') : __('Créer') }}</flux:button>
            </div>
        </form>
    </flux:modal>

    <flux:modal name="organisation-form-sub-service" class="w-full max-w-xl">
        <form wire:submit="enregistrerNoeud" class="space-y-6">
            <flux:heading level="2">{{ $noeudEnEditionId ? __('Modifier le sous-service') : __('Ajouter un sous-service') }}</flux:heading>
            <flux:text class="text-xs text-zinc-500">{{ __('Un sous-service - le niveau le plus fin, rattaché à un Service.') }}</flux:text>

            <x-organisation.champs-formulaire avec-service-pont creation-auto :titre-chef="App\Models\OrganizationUnit::titreChef(App\Models\OrganizationUnit::TYPE_SUB_SERVICE)" :responsables="$this->responsablesPotentiels" :services-reels="$this->servicesReels" />

            <div class="flex justify-end gap-2 border-t border-brand-border pt-4 dark:border-zinc-700">
                <flux:modal.close><flux:button variant="ghost">{{ __('Annuler') }}</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary" icon="check">{{ $noeudEnEditionId ? __('Enregistrer') : __('Créer') }}</flux:button>
            </div>
        </form>
    </flux:modal>

    {{-- ===== Fenêtre « Déplacer » ===== --}}
    <flux:modal name="organisation-deplacement" class="w-full max-w-lg">
        <div class="space-y-6">
            <flux:heading level="2">{{ __('Déplacer l\'entité') }}</flux:heading>
            {{-- N'ajoute pas de texte indicatif, qui doublonne l'option vide juste en dessous. --}}
            <flux:select wire:model="nouveauParentId" :label="__('Nouveau parent')">
                <flux:select.option value="">{{ __('Racine') }}</flux:select.option>
                @foreach ($this->tousLesNoeuds as $candidat)
                    @if ($candidat->id !== $noeudADeplacerId)
                        <flux:select.option value="{{ $candidat->id }}">{{ $candidat->cheminComplet($this->tousLesNoeuds) }}</flux:select.option>
                    @endif
                @endforeach
            </flux:select>
            <div class="flex justify-end gap-2 border-t border-brand-border pt-4 dark:border-zinc-700">
                <flux:modal.close><flux:button variant="ghost">{{ __('Annuler') }}</flux:button></flux:modal.close>
                <flux:button variant="primary" icon="check" wire:click="deplacerNoeud">{{ __('Déplacer') }}</flux:button>
            </div>
        </div>
    </flux:modal>
</section>
