{{-- Squelettes dessinés page par page (forme de l'ancien design), copiés par app.js quand une page n'a pas encore d'empreinte. --}}
{{-- Rendu une seule fois et gardé en cache par skeleton/page.blade.php, puis placé dans un <template> inerte. --}}
@php
    $pages = [
        'tableau-de-bord' => '^/dashboard$',
        'liste' => '^/courriers/rechercher$',
        'mes-courriers' => '^/courriers/(mes-courriers|enregistres)$',
        'enregistrement' => '^/courriers/(nouveau|confidentiel)$',
        'numerisation' => '^/courriers/(\d+/)?numeriser$',
        'calendrier' => '^/courriers/calendrier$',
        'modification' => '^/courriers/\d+/modifier$',
        'fiche' => '^/courriers/\d+$',
        'trois-colonnes' => '^/(dossiers-classement|admin/organisation)$',
        'armoires' => '^/armoires$',
        'utilisateurs' => '^/admin/utilisateurs$',
        'profils' => '^/admin/profils$',
        'regles' => '^/admin/regles-classement$',
        'parametres' => '^/admin/parametres$',
        'dossier-surveille' => '^/admin/dossier-surveille$',
        'securite' => '^/admin/securite-audit$',
        'erreurs' => '^/admin/erreurs$',
        'statistiques' => '^/statistiques$',
        'rapports' => '^/rapports(/[a-z]+)?$',
        'notifications' => '^/notifications$',
        'compte' => '^/settings/',
        'generique' => '',
    ];
    $carte = 'rounded-2xl border border-brand-border bg-white dark:border-zinc-800 dark:bg-zinc-900';
    // Pages dont l'en-tête n'a ni fil d'Ariane ni pastille ronde.
    $sansEntete = ['tableau-de-bord', 'compte', 'notifications'];
@endphp

@foreach ($pages as $cle => $motif)
    <div class="hidden space-y-6" data-squelette="{{ $cle }}" data-motif="{{ $motif }}">
        @unless (in_array($cle, $sansEntete, true))
            {{-- En-tête commun : fil d'Ariane, pastille ronde, titre et sous-titre. --}}
            <div class="skeleton h-4 w-56 max-w-[60%] rounded"></div>
            <div class="flex items-center gap-3">
                <div class="skeleton size-11 shrink-0 rounded-full"></div>
                <div class="min-w-0 flex-1 space-y-2">
                    <div class="skeleton h-6 w-48 max-w-[50%] rounded"></div>
                    <div class="skeleton h-4 w-96 max-w-[80%] rounded"></div>
                </div>
                <div class="skeleton hidden h-10 w-40 rounded-lg sm:block"></div>
            </div>
        @endunless

        @switch($cle)
            @case('tableau-de-bord')
                {{-- Carte de bienvenue, cartes de chiffres et notifications, puis derniers courriers. --}}
                <div class="{{ $carte }} flex items-center gap-4 p-5">
                    <div class="skeleton size-12 shrink-0 rounded-full"></div>
                    <div class="flex-1 space-y-2"><div class="skeleton h-5 w-40 rounded"></div><div class="skeleton h-4 w-72 max-w-full rounded"></div></div>
                    <div class="skeleton hidden h-4 w-40 rounded md:block"></div>
                </div>
                <div class="grid items-start gap-6 xl:grid-cols-[minmax(0,1fr)_340px]">
                    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        @for ($i = 0; $i < 6; $i++)
                            <div class="{{ $carte }} space-y-4 border-l-4 p-5">
                                <div class="skeleton h-3.5 w-28 rounded"></div>
                                <div class="skeleton h-9 w-12 rounded"></div>
                                <div class="skeleton h-3.5 w-36 max-w-full rounded"></div>
                            </div>
                        @endfor
                    </div>
                    <div class="{{ $carte }}"><div class="p-5"><div class="skeleton h-5 w-32 rounded"></div></div><ul class="divide-y divide-zinc-100 dark:divide-zinc-800"><x-skeleton.list-items :items="3" /></ul></div>
                </div>
                <div class="flex items-center justify-between"><div class="skeleton h-5 w-56 rounded"></div><div class="skeleton h-5 w-36 rounded"></div></div>
                <x-skeleton.tableau :cols="5" :rows="4" />
                @break

            @case('liste')
                <div class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_380px]">
                    <div class="space-y-6">
                        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">@for ($i = 0; $i < 4; $i++)<x-skeleton.card />@endfor</div>
                        <div class="{{ $carte }} flex gap-3 p-4"><div class="skeleton h-11 flex-1 rounded-lg"></div><div class="skeleton h-11 w-36 rounded-lg"></div></div>
                        <x-skeleton.tableau :cols="5" :rows="6" titre />
                    </div>
                    <div class="{{ $carte }} hidden self-start lg:block"><x-skeleton.panel :lignes="5" /></div>
                </div>
                @break

            @case('mes-courriers')
                {{-- Onglets, recherche, puis la liste. --}}
                <div class="flex gap-3">@for ($i = 0; $i < 3; $i++)<div class="skeleton h-10 w-40 rounded-lg"></div>@endfor</div>
                <div class="{{ $carte }} flex gap-3 p-4"><div class="skeleton h-11 flex-1 rounded-lg"></div><div class="skeleton h-11 w-28 rounded-lg"></div></div>
                <div class="skeleton h-10 w-56 rounded-lg"></div>
                <x-skeleton.tableau :cols="6" :rows="6" />
                @break

            @case('enregistrement')
                {{-- Étapes, puis le document à gauche et son aperçu à droite. --}}
                <div class="{{ $carte }} flex items-center gap-4 p-4">
                    @for ($i = 0; $i < 5; $i++)
                        <div class="skeleton size-9 shrink-0 rounded-full"></div>
                        <div class="hidden flex-1 space-y-1.5 md:block"><div class="skeleton h-4 w-24 rounded"></div><div class="skeleton h-3 w-28 rounded"></div></div>
                    @endfor
                </div>
                <div class="grid gap-6 lg:grid-cols-[minmax(0,1.6fr)_minmax(0,1fr)]">
                    <x-skeleton.carte :champs="1" colonnes="grid-cols-1" :lignes="1" class="self-start" />
                    <x-skeleton.carte bloc="h-72" />
                </div>
                @break

            @case('numerisation')
                <x-skeleton.carte :champs="1" colonnes="grid-cols-1" />
                <x-skeleton.carte :lignes="3" />
                @break

            @case('calendrier')
                <div class="{{ $carte }} space-y-4 p-5">
                    <div class="flex items-center justify-between"><div class="skeleton h-6 w-48 rounded"></div><div class="flex gap-2">@for ($i = 0; $i < 4; $i++)<div class="skeleton size-9 rounded-lg"></div>@endfor</div></div>
                    <div class="grid grid-cols-5 gap-2">@for ($i = 0; $i < 20; $i++)<div class="skeleton h-24 rounded-lg"></div>@endfor</div>
                </div>
                @break

            @case('modification')
                <div class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_360px]">
                    <x-skeleton.carte :champs="8" />
                    <div class="space-y-6"><x-skeleton.carte bloc="h-40" /><x-skeleton.carte :lignes="5" /></div>
                </div>
                @break

            @case('fiche')
                {{-- Boutons d'action, onglets, informations à gauche ; aperçu et actions rapides à droite. --}}
                <div class="flex flex-wrap items-center gap-3">@for ($i = 0; $i < 3; $i++)<div class="skeleton h-11 w-40 rounded-lg"></div>@endfor</div>
                <div class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_360px]">
                    <div class="space-y-6">
                        <div class="flex gap-6 border-b border-brand-border pb-3 dark:border-zinc-800">@for ($i = 0; $i < 5; $i++)<div class="skeleton h-5 w-24 rounded"></div>@endfor</div>
                        <div class="{{ $carte }} space-y-5 p-6">
                            <div class="flex justify-between"><div class="skeleton h-5 w-48 rounded"></div><div class="skeleton h-9 w-44 rounded-lg"></div></div>
                            <div class="grid gap-5 sm:grid-cols-3">
                                @for ($i = 0; $i < 12; $i++)<div class="space-y-2"><div class="skeleton h-3 w-24 rounded"></div><div class="skeleton h-4 w-3/4 rounded"></div></div>@endfor
                            </div>
                        </div>
                    </div>
                    <div class="space-y-6"><x-skeleton.carte bloc="h-44" /><x-skeleton.carte :champs="2" colonnes="grid-cols-2" /></div>
                </div>
                @break

            @case('trois-colonnes')
                <div class="grid gap-6 lg:grid-cols-[280px_minmax(0,1fr)_360px]">
                    <x-skeleton.carte :lignes="9" class="self-start" />
                    <x-skeleton.tableau :cols="3" :rows="7" titre />
                    <x-skeleton.carte bloc="h-24" :lignes="4" class="self-start" />
                </div>
                @break

            @case('armoires')
                {{-- Recherche, liste des armoires à gauche, armoire ouverte à droite. --}}
                <div class="skeleton h-12 w-full rounded-2xl"></div>
                <div class="grid items-start gap-6 lg:grid-cols-[300px_minmax(0,1fr)]">
                    <div class="{{ $carte }} space-y-2 p-2">
                        @for ($i = 0; $i < 3; $i++)
                            <div class="flex items-center gap-3 rounded-xl p-3">
                                <div class="skeleton size-11 shrink-0 rounded-lg"></div>
                                <div class="flex-1 space-y-1.5"><div class="skeleton h-4 w-24 rounded"></div><div class="skeleton h-3 w-32 rounded"></div></div>
                                <div class="skeleton size-9 shrink-0 rounded-full"></div>
                            </div>
                        @endfor
                    </div>
                    <div class="overflow-hidden rounded-2xl border-[3px] border-[#0c1f6e] bg-[#0c1f6e]">
                        <div class="flex items-center gap-3 p-3">
                            <div class="size-14 shrink-0 rounded-xl bg-[#1c3b9c]"></div>
                            <div class="flex-1 space-y-2"><div class="h-6 w-40 rounded bg-[#1c3b9c]"></div><div class="h-4 w-28 rounded bg-[#1c3b9c]"></div></div>
                            <div class="hidden gap-3 sm:flex">@for ($i = 0; $i < 3; $i++)<div class="h-10 w-28 rounded-xl bg-[#1c3b9c]"></div>@endfor</div>
                        </div>
                        <div class="space-y-3 rounded-b-xl bg-[#dfe2e7] p-2">
                            @for ($e = 0; $e < 4; $e++)
                                <div class="flex h-36 items-end gap-[3px] overflow-hidden rounded bg-[#e9ebee] px-14 pb-2">
                                    @for ($i = 0; $i < 14; $i++)<div class="skeleton h-28 w-[30px] shrink-0 rounded-[3px]"></div>@endfor
                                </div>
                            @endfor
                        </div>
                    </div>
                </div>
                @break

            @case('utilisateurs')
                <div>
                    <div class="rounded-t-2xl border border-b-0 border-brand-border bg-white p-4 dark:border-zinc-800 dark:bg-zinc-900">
                        <div class="skeleton h-11 w-full rounded-lg"></div>
                        <div class="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">@for ($i = 0; $i < 4; $i++)<div class="skeleton h-11 rounded-lg"></div>@endfor</div>
                    </div>
                    <x-skeleton.tableau :cols="7" :rows="6" class="rounded-t-none!" />
                </div>
                @break

            @case('profils')
                <div>
                    <div class="rounded-t-2xl border border-b-0 border-brand-border bg-white p-4 dark:border-zinc-800 dark:bg-zinc-900"><div class="skeleton h-11 w-full rounded-lg"></div></div>
                    <x-skeleton.tableau :cols="4" :rows="5" class="rounded-t-none!" />
                </div>
                @break

            @case('regles')
                <div class="grid gap-8 lg:grid-cols-[minmax(0,2fr)_minmax(0,3fr)]">
                    <x-skeleton.carte :champs="4" colonnes="grid-cols-1" />
                    <div class="space-y-4"><x-skeleton.carte :lignes="2" /><x-skeleton.carte :lignes="4" /></div>
                </div>
                @break

            @case('parametres')
                <div class="grid gap-6 lg:grid-cols-[260px_minmax(0,1fr)]">
                    <x-skeleton.carte :lignes="10" />
                    <x-skeleton.carte :champs="4" class="self-start" />
                </div>
                @break

            @case('dossier-surveille')
                <x-skeleton.carte :lignes="2" />
                <x-skeleton.carte bloc="h-11 max-w-xs" :lignes="1" />
                <x-skeleton.carte :lignes="3" />
                @break

            @case('securite')
                <div class="skeleton h-10 w-[36rem] max-w-full rounded-lg"></div>
                <div class="{{ $carte }} grid gap-4 p-4 sm:grid-cols-4">@for ($i = 0; $i < 4; $i++)<div class="skeleton h-11 rounded-lg"></div>@endfor</div>
                <x-skeleton.tableau :cols="5" :rows="6" />
                @break

            @case('erreurs')
                <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">@for ($i = 0; $i < 4; $i++)<x-skeleton.card />@endfor</div>
                <div class="grid gap-4 sm:grid-cols-3">@for ($i = 0; $i < 3; $i++)<x-skeleton.carte :lignes="2" />@endfor</div>
                <x-skeleton.tableau :cols="5" :rows="4" />
                @break

            @case('statistiques')
                <div class="{{ $carte }} flex flex-wrap gap-3 p-4">@for ($i = 0; $i < 3; $i++)<div class="skeleton h-11 w-56 max-w-full rounded-lg"></div>@endfor</div>
                <div class="grid grid-cols-2 gap-4 md:grid-cols-3 xl:grid-cols-5">@for ($i = 0; $i < 5; $i++)<x-skeleton.card />@endfor</div>
                <div class="grid gap-4 xl:grid-cols-2"><x-skeleton.carte bloc="h-56" /><x-skeleton.carte bloc="h-56" /></div>
                @break

            @case('rapports')
                <x-skeleton.carte :champs="8" />
                @break

            @case('notifications')
                <div class="skeleton h-4 w-40 rounded"></div>
                <div class="flex items-center justify-between"><div class="skeleton h-6 w-36 rounded"></div><div class="skeleton h-10 w-48 rounded-lg"></div></div>
                <div class="{{ $carte }}"><ul class="divide-y divide-zinc-100 dark:divide-zinc-800"><x-skeleton.list-items :items="6" /></ul></div>
                @break

            @case('compte')
                {{-- « Paramètres » : menu à gauche, réglages à droite. --}}
                <div class="space-y-2"><div class="skeleton h-8 w-48 rounded"></div><div class="skeleton h-4 w-80 max-w-full rounded"></div></div>
                <div class="flex items-start gap-8 border-t border-brand-border pt-6 max-md:flex-col dark:border-zinc-800">
                    <div class="w-full space-y-3 md:w-[220px]">@for ($i = 0; $i < 3; $i++)<div class="skeleton h-9 rounded-lg"></div>@endfor</div>
                    <div class="w-full flex-1 space-y-6"><x-skeleton.carte bloc="h-24" /><x-skeleton.carte :champs="4" /></div>
                </div>
                @break

            @default
                <x-skeleton.carte :lignes="6" />
        @endswitch
    </div>
@endforeach
