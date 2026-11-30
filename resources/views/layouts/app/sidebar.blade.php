<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
    @include('partials.head')
</head>
{{-- Utilise le fond de surface de la marque pour la page. --}}

<body class="min-h-screen bg-brand-surface dark:bg-zinc-800" data-gec-connecte>
    <x-chargement-page />
    {{-- Utilise le bleu marine de la marque pour la barre latérale, en mode sombre seulement pour elle. --}}
    {{-- Garde la barre latérale en place et ouverte quand la page se rafraîchit. --}}
    @persist('app-sidebar')
    {{-- Élargit la barre latérale à 18 rem, car la largeur par défaut tronquait les libellés. --}}
    {{-- Positionne le calque décoratif de la marque derrière la barre latérale. --}}
    <flux:sidebar sticky collapsible="mobile"
        class="dark relative isolate w-72 border-e border-white/10 bg-linear-to-b from-brand-sidebar-bg-from to-brand-sidebar-bg-to">
        <x-sidebar-artwork />

        <flux:sidebar.header>
            <x-app-logo :sidebar="true" href="{{ route('dashboard') }}" wire:navigate />
            <flux:sidebar.collapse class="lg:hidden" />
        </flux:sidebar.header>

        {{-- Reprend la barre latérale de la maquette fournie. --}}
        {{-- Pilote chaque entrée de menu par un privilège. --}}
        @php
            $u = auth()->user();
            $menu = [
                'tableau_de_bord' => $u->hasPrivilege('dashboard.voir'),
                // Donne à « Tous les courriers » sa propre clé de menu, l'agent gardant la recherche sans l'entrée.
                'courriers_mes' => $u->can('voirMesCourriers', App\Models\Courrier::class),
                'courriers_tous' => $u->can('rechercher', App\Models\Courrier::class) && $u->hasPrivilege('courriers.menu_tous_les_courriers'),
                'courriers_calendrier' => $u->can('calendrier', App\Models\Courrier::class),
                'courriers_nouveau' => $u->can('create', App\Models\Courrier::class),
                'courriers_numeriser' => $u->can('numeriser', App\Models\Courrier::class),
                'courriers_affectations' =>
                    $u->hasPrivilege('courriers.affecter_tout') || $u->hasPrivilege('courriers.affecter_service'),
                'courriers_traitement' =>
                    $u->hasPrivilege('courriers.traiter_tout') || $u->hasPrivilege('courriers.traiter_affecte'),
                'dossiers_tous' => $u->can('viewAny', App\Models\DossierClassement::class),
                'dossiers_creer' => $u->can('create', App\Models\DossierClassement::class),
                'admin_utilisateurs' => $u->can('gererUtilisateurs', App\Models\Privilege::class),
                'admin_profils' => $u->can('gerer', App\Models\Privilege::class),
                'admin_organisation' => $u->can('viewAny', App\Models\OrganizationUnit::class),
                'admin_regles' => $u->can('viewAny', App\Models\RegleClassement::class),
                'admin_automatisation' => $u->hasPrivilege('administration.automatisation'),
                'admin_workflows' => $u->hasPrivilege('administration.workflows'),
                'admin_sla' => $u->hasPrivilege('administration.sla'),
                'admin_dossier_surveille' => $u->hasPrivilege('administration.dossier_surveille'),
                'admin_audit' => $u->hasPrivilege('administration.audit'),
                'admin_erreurs' => $u->hasPrivilege('administration.erreurs'),
                'stats_dashboard' => $u->hasPrivilege('statistiques.consulter'),
                'stats_rapports' => \App\Livewire\Backend\Rapports::famillesAutorisees($u) !== [],
                'notifications' => $u->hasPrivilege('general.notifications'),
                'aide' => $u->hasPrivilege('general.aide'),
            ];
            // Exige aussi l'accès à la page des dossiers pour « Archives ».
            $menu['dossiers_archives'] = $menu['dossiers_tous'] && $u->hasPrivilege('dossiers_classement.archives');
            $groupe = fn(string $prefixe) => collect($menu)
                ->filter(fn($visible, $cle) => str_starts_with($cle, $prefixe) && $visible)
                ->isNotEmpty();

            // Affiche le compteur une seule fois au premier rendu, puis le resynchronise à chaque navigation depuis la cloche.
$compteurNotificationsNonLues = $menu['notifications'] ? $u->unreadNotifications()->count() : 0;
        @endphp
        <flux:sidebar.nav>
            @if ($menu['tableau_de_bord'])
                <flux:sidebar.group :heading="__('Général')" class="grid">
                    <flux:sidebar.item icon="home" :href="route('dashboard')"
                        :current="request()->routeIs('dashboard')" wire:navigate>
                        {{ __('Tableau de bord') }}
                    </flux:sidebar.item>
                </flux:sidebar.group>
            @endif

            {{-- Replie les autres groupes quand on en ouvre un. --}}
            <ui-disclosure-group exclusive>
                @if ($groupe('courriers_'))
                    <flux:sidebar.group :heading="__('Courriers')" expandable
                        :expanded="request()->routeIs(['courriers.mes-courriers', 'courriers.rechercher', 'courriers.nouveau', 'courriers.confidentiel', 'courriers.numeriser-nouveau', 'courriers.calendrier']) && request()->query('sens') === null"
                        icon="envelope" class="grid">
                        @if ($menu['courriers_mes'])
                            <flux:sidebar.item icon="inbox-stack" :href="route('courriers.mes-courriers')"
                                :current="request()->routeIs('courriers.mes-courriers')" wire:navigate>
                                {{ __('Mes courriers') }}
                            </flux:sidebar.item>
                        @endif
                        @if ($menu['courriers_tous'])
                            <flux:sidebar.item icon="list-bullet" :href="route('courriers.rechercher')"
                                :current="request()->routeIs('courriers.rechercher') && request()->query('sens') === null"
                                wire:navigate>
                                {{ __('Tous les courriers') }}
                            </flux:sidebar.item>
                        @endif
                        @if ($menu['courriers_calendrier'])
                            <flux:sidebar.item icon="calendar-days" :href="route('courriers.calendrier')"
                                :current="request()->routeIs('courriers.calendrier')" wire:navigate>
                                {{ __('Calendrier') }}
                            </flux:sidebar.item>
                        @endif
                        @if ($menu['courriers_nouveau'])
                            <flux:sidebar.item icon="document-plus" :href="route('courriers.nouveau')"
                                :current="request()->routeIs('courriers.nouveau')" wire:navigate>
                                {{ __('Enregistrer un courrier') }}
                            </flux:sidebar.item>
                        @endif
                        {{-- Donne à la numérisation son propre privilège. --}}
                        @if ($menu['courriers_numeriser'])
                            <flux:sidebar.item icon="camera" :href="route('courriers.numeriser-nouveau')"
                                :current="request()->routeIs('courriers.numeriser-nouveau')" wire:navigate>
                                {{ __('Numérisation & OCR') }}
                            </flux:sidebar.item>
                        @endif
                        {{-- Retire « Transferts », doublon de « Tous les courriers ». --}}
                        {{-- Laisse l'affectation et le traitement à la fiche du courrier, sans page dédiée. --}}
                        @if ($menu['courriers_affectations'])
                            <x-sidebar-item-a-venir icon="user-plus">{{ __('Affectations') }}</x-sidebar-item-a-venir>
                        @endif
                        @if ($menu['courriers_traitement'])
                            <x-sidebar-item-a-venir
                                icon="chat-bubble-left-right">{{ __('Traitement & Réponse') }}</x-sidebar-item-a-venir>
                        @endif
                    </flux:sidebar.group>
                @endif

                {{-- Donne un seul lien vers la page des dossiers, dont l'arborescence et les nœuds virtuels se choisissent dessus. --}}
                {{-- Exige aussi l'accès à la page pour « Créer un dossier » et « Archives ». --}}
                @if ($menu['dossiers_tous'])
                    <flux:sidebar.group :heading="__('Dossiers & Archives')" expandable
                        :expanded="request()->routeIs('dossiers-classement.index')" icon="folder" class="grid">
                        <flux:sidebar.item icon="folder-open" :href="route('dossiers-classement.index')"
                            :current="request()->routeIs('dossiers-classement.index') && request()->query('noeud') === null && request()->query('creer') === null"
                            wire:navigate>
                            {{ __('Tous les dossiers') }}
                        </flux:sidebar.item>
                        @if ($menu['dossiers_creer'])
                            <flux:sidebar.item icon="folder-plus"
                                :href="route('dossiers-classement.index', ['creer' => 1])" :current="false"
                                wire:navigate>
                                {{ __('Créer un dossier') }}
                            </flux:sidebar.item>
                        @endif
                        @if ($menu['dossiers_archives'])
                            <flux:sidebar.item icon="archive-box"
                                :href="route('dossiers-classement.index', ['noeud' => 'archives'])"
                                :current="request()->routeIs('dossiers-classement.index') && request()->query('noeud') === 'archives'"
                                wire:navigate>
                                {{ __('Archives') }}
                            </flux:sidebar.item>
                        @endif
                    </flux:sidebar.group>
                @endif

                {{-- Retire « Recherche avancée », doublon de « Tous les courriers ». --}}

                {{-- Affiche le groupe dès qu'une de ses entrées l'est. --}}
                @if ($groupe('admin_'))
                    {{-- Retire « Privilèges », absorbé par la page des utilisateurs. --}}
                    <flux:sidebar.group :heading="__('Configuration')" expandable
                        :expanded="request()->routeIs(['admin.utilisateurs', 'admin.profils', 'admin.regles', 'admin.organisation', 'admin.parametres', 'admin.dossier-surveille', 'admin.securite-audit', 'admin.erreurs'])"
                        icon="cog-6-tooth" class="grid">
                        {{-- Sépare le privilège de gérer les utilisateurs de celui de gérer les privilèges. --}}
                        @if ($menu['admin_utilisateurs'])
                            <flux:sidebar.item icon="users" :href="route('admin.utilisateurs')"
                                :current="request()->routeIs('admin.utilisateurs')" wire:navigate>
                                {{ __('Utilisateurs & Accès') }}
                            </flux:sidebar.item>
                        @endif
                        @if ($menu['admin_profils'])
                            <flux:sidebar.item icon="identification" :href="route('admin.profils')"
                                :current="request()->routeIs('admin.profils')" wire:navigate>
                                {{ __('Profils') }}
                            </flux:sidebar.item>
                        @endif
                        {{-- Remplace la page des services par l'organigramme. --}}
                        @if ($menu['admin_organisation'])
                            <flux:sidebar.item icon="building-office-2" :href="route('admin.organisation')"
                                :current="request()->routeIs('admin.organisation')" wire:navigate>
                                {{ __('Organisation') }}
                            </flux:sidebar.item>
                        @endif
                        @if ($menu['admin_regles'])
                            <flux:sidebar.item icon="adjustments-horizontal" :href="route('admin.regles')"
                                :current="request()->routeIs('admin.regles')" wire:navigate>
                                {{ __('Référentiels') }}
                            </flux:sidebar.item>
                        @endif
                        @if ($menu['admin_automatisation'])
                            <x-sidebar-item-a-venir icon="bolt">{{ __('Automatisation') }}</x-sidebar-item-a-venir>
                        @endif
                        @if ($menu['admin_workflows'])
                            <x-sidebar-item-a-venir
                                icon="arrow-path-rounded-square">{{ __('Workflows') }}</x-sidebar-item-a-venir>
                        @endif
                        {{-- Remplace « SLA et alertes » par « Paramètres système », une vraie page. --}}
                        @if ($menu['admin_sla'])
                            <flux:sidebar.item icon="adjustments-horizontal" :href="route('admin.parametres')"
                                :current="request()->routeIs('admin.parametres')" wire:navigate>
                                {{ __('Paramètres système') }}
                            </flux:sidebar.item>
                        @endif
                        {{-- Place ici la configuration du dossier surveillé. --}}
                        @if ($menu['admin_dossier_surveille'])
                            <flux:sidebar.item icon="folder-open" :href="route('admin.dossier-surveille')"
                                :current="request()->routeIs('admin.dossier-surveille')" wire:navigate>
                                {{ __('Dossier surveillé') }}
                            </flux:sidebar.item>
                        @endif
                        {{-- Pointe vers la page de conformité de l'archivage. --}}
                        @if ($menu['admin_audit'])
                            <flux:sidebar.item icon="shield-check" :href="route('admin.securite-audit')"
                                :current="request()->routeIs('admin.securite-audit')" wire:navigate>
                                {{ __('Sécurité & Audit') }}
                            </flux:sidebar.item>
                        @endif
                        {{-- Signale par une pastille les erreurs pas encore ouvertes. --}}
                        @if ($menu['admin_erreurs'])
                            @php($erreursNonVues = \App\Models\JournalErreur::nonVues())
                            <flux:sidebar.item icon="bug-ant" :href="route('admin.erreurs')"
                                :current="request()->routeIs('admin.erreurs')" :badge="$erreursNonVues ?: null" badge:color="red" wire:navigate>
                                {{ __('Moniteur d\'erreurs') }}
                            </flux:sidebar.item>
                        @endif
                    </flux:sidebar.group>
                @endif

                {{-- Ajoute « Statistiques et rapports », distinct du tableau de bord. --}}
                @if ($menu['stats_dashboard'])
                    <flux:sidebar.group :heading="__('Statistiques')" icon="chart-bar" class="grid">
                        {{-- Pointe vers la page des statistiques. --}}
                        @if ($menu['stats_dashboard'])
                            <flux:sidebar.item icon="chart-bar" :href="route('statistiques.index')"
                                :current="request()->routeIs('statistiques.index')" wire:navigate>
                                {{ __('Statistiques') }}
                            </flux:sidebar.item>
                        @endif
                    </flux:sidebar.group>
                @endif

                {{-- Ajoute un sous-menu « Rapports » par type de données. --}}
                @if ($menu['stats_rapports'])
                    <flux:sidebar.group :heading="__('Rapports')" expandable
                        :expanded="request()->routeIs('rapports.index')" icon="document-chart-bar" class="grid">
                        @foreach (['courriers' => 'envelope', 'transferts' => 'arrow-right-circle', 'affectations' => 'user-plus', 'decharges' => 'archive-box-arrow-down', 'dossiers' => 'folder'] as $famille => $icone)
                            @continue (! auth()->user()->hasPrivilege(\App\Livewire\Backend\Rapports::privilege($famille)))
                            <flux:sidebar.item :icon="$icone" :href="route('rapports.index', $famille)"
                                :current="request()->routeIs('rapports.index') && (request()->route('famille') ?? 'courriers') === $famille"
                                wire:navigate>
                                {{ __(\App\Livewire\Backend\Rapports::FAMILLES[$famille]) }}
                            </flux:sidebar.item>
                        @endforeach
                    </flux:sidebar.group>
                @endif

                {{-- Ajoute « Notifications » comme groupe à part entière, en plus de la cloche. --}}
                @if ($menu['notifications'])
                    <flux:sidebar.group :heading="__('Notifications')" icon="bell" class="grid">
                        <flux:sidebar.item icon="bell" :href="route('notifications.index')"
                            :current="request()->routeIs('notifications.index')" wire:navigate
                            :badge="(string) $compteurNotificationsNonLues" badge-color="red"
                            badge:id="sidebar-notifications-badge"
                            badge:class="badge-notif-pop {{ $compteurNotificationsNonLues > 0 ? '' : 'hidden' }}">
                            {{ __('Notifications') }}
                        </flux:sidebar.item>
                    </flux:sidebar.group>
                @endif
                <flux:sidebar.group>
                    <flux:sidebar.item icon="cog" :href="route('profile.edit')"
                        :current="request()->routeIs('profile.edit')" wire:navigate>
                        {{ __('Paramètres') }}
                    </flux:sidebar.item>
                </flux:sidebar.group>

            </ui-disclosure-group>

            {{-- Ajoute « Aide » comme groupe distinct de « Paramètres ». --}}
            {{-- Retire le groupe d'aide tant qu'aucune page d'aide n'existe. --}}

            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <flux:sidebar.item as="button" type="submit" icon="arrow-right-start-on-rectangle" class="w-full"
                    data-test="logout-button-sidebar">
                    {{ __('Déconnexion') }}
                </flux:sidebar.item>
            </form>
        </flux:sidebar.nav>

        <flux:spacer />

        {{-- Affiche le slogan de la marque en bas de la barre latérale, sous « Déconnexion ». --}}
        <div aria-hidden="true" class="pointer-events-none px-1 pb-1">
            <p class="text-xs leading-snug font-light italic" style="color: var(--color-brand-blue)">
                Protéger aujourd'hui,<br>bâtir demain.
            </p>
            <div class="mt-2 h-px w-10" style="background-color: var(--color-brand-blue); opacity: 0.6"></div>
        </div>
    </flux:sidebar>
    @endpersist

    {{-- Resynchronise le lien actif après chaque navigation, la barre latérale étant persistante. --}}
    <script nonce="{{ Vite::cspNonce() }}">
        function synchroniserLienSidebarActif() {
            document.querySelectorAll('[data-flux-sidebar-item]').forEach((lien) => {
                const href = lien.getAttribute('href');

                if (!href) {
                    return;
                }

                const cible = new URL(href, window.location.origin);
                const actif = cible.pathname === window.location.pathname &&
                    cible.search === window.location.search;

                lien.toggleAttribute('data-current', actif);
            });
        }

        document.addEventListener('livewire:navigated', synchroniserLienSidebarActif);

        // Resynchronise le badge de notifications de la barre latérale depuis le compteur de la cloche.
        // Évite d'écrire en clair le nom du menu dans ce script, qui part même sans le privilège.
        function synchroniserBadgeNotifsSidebar() {
            const cloche = document.querySelector('[data-notifications-non-lues]');
            const badge = document.getElementById('sidebar-notifications-badge');

            if (!cloche || !badge) {
                return;
            }

            const nombre = parseInt(cloche.dataset.notificationsNonLues, 10) || 0;

            badge.textContent = nombre > 9 ? '9+' : String(nombre);
            badge.classList.toggle('hidden', nombre === 0);
        }

        document.addEventListener('livewire:navigated', synchroniserBadgeNotifsSidebar);
        // Relit le compteur de la cloche une fois le DOM mis à jour, après un « marquer comme lu ».
        window.addEventListener('notifications-mises-a-jour', () => setTimeout(synchroniserBadgeNotifsSidebar));
    </script>

    <!-- Menu utilisateur mobile -->
    <flux:header sticky class="lg:hidden">
        <flux:sidebar.toggle class="lg:hidden" icon="bars-2" inset="left" />

        <flux:spacer />

        <flux:dropdown position="top" align="end">
            <flux:profile :initials="auth()->user()->initials()" :avatar="auth()->user()->photoUrl()" icon-trailing="chevron-down" />

            <flux:menu>
                @include('partials.user-menu-items')
            </flux:menu>
        </flux:dropdown>
    </flux:header>

    {{-- Affiche la barre de navigation de bureau, avec la recherche rapide et le raccourci Ctrl ou Cmd + K. --}}
    <flux:header sticky
        class="hidden items-center gap-3 border-b border-zinc-200 bg-white px-6 py-3 lg:flex dark:border-zinc-700 dark:bg-zinc-900">
        @can('rechercher', App\Models\Courrier::class)
            <form action="{{ route('courriers.rechercher') }}" method="GET" class="max-w-md flex-1"
                x-data="{}" x-on:keydown.window.cmd.k.prevent="$refs.champRecherche.focus()"
                x-on:keydown.window.ctrl.k.prevent="$refs.champRecherche.focus()">
                <flux:input x-ref="champRecherche" type="search" name="q" icon="magnifying-glass" kbd="Ctrl+K"
                    :placeholder="__('Rechercher un courrier, une référence, un expéditeur…')" />
            </form>
        @endcan

        <flux:spacer />

        <div class="hidden items-center gap-2 text-zinc-500 xl:flex dark:text-zinc-400">
            <flux:icon.calendar class="size-4" />
            <flux:text class="text-sm">{{ now()->translatedFormat('l j F Y') }} · {{ now()->format('H:i') }}
            </flux:text>
        </div>

        {{-- Applique les mêmes privilèges que les menus de la barre latérale, la cloche restant hors du bloc persistant. --}}
        @if (auth()->user()->hasPrivilege('general.notifications'))
            <livewire:backend.notification-bell />
        @endif

        @if (auth()->user()->hasPrivilege('general.aide'))
            <flux:button variant="ghost" icon="question-mark-circle" size="sm" square :aria-label="__('Aide')" />
        @endif

        <flux:dropdown position="bottom" align="end">
            <button type="button"
                class="group flex items-center gap-2 rounded-lg p-1 hover:bg-zinc-800/5 dark:hover:bg-white/15">
                <flux:avatar size="sm" circle :initials="auth()->user()->initials()" :src="auth()->user()->photoUrl()" />
                <div class="hidden text-start sm:block">
                    <div class="text-sm font-medium text-zinc-800 dark:text-white">{{ auth()->user()->name }}</div>
                    <div class="text-xs text-zinc-500 dark:text-zinc-400">
                        {{ auth()->user()->profil?->nom ?? __('Utilisateur') }}</div>
                </div>
                <flux:icon.chevron-down class="size-4 text-zinc-400" />
            </button>

            <flux:menu>
                @include('partials.user-menu-items')
            </flux:menu>
        </flux:dropdown>
    </flux:header>

    {{ $slot }}

    @persist('toast')
        <flux:toast.group position="top end">
            <flux:toast />
        </flux:toast.group>
    @endpersist

    @fluxScripts(['nonce' => Vite::cspNonce()])
</body>

</html>
