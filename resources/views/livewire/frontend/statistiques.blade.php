{{-- Affiche l'analyse : neuf chiffres clés puis une comparaison en barres ou en anneau. --}}
@php
    $carte = 'rounded-2xl border border-brand-border bg-white shadow-sm dark:border-zinc-700 dark:bg-zinc-900';
    $marine = '#15296B'; $or = '#D4A72C'; $bleu = '#2563EB'; $vert = '#16A34A'; $rouge = '#DC2626'; $ambre = '#F59E0B'; $ardoise = '#64748B';
    $ch = $this->chiffres;
    $d = $this->delais;
    $teintes = [$marine, $or, $bleu, '#94A3B8', '#0EA5E9', '#B45309', $vert, '#7C3AED'];
    $titre = fn (string $t) => '<div class="mb-3 flex items-center gap-2"><span class="h-5 w-1 rounded-full" style="background:#D4A72C"></span><h2 class="text-lg font-semibold">'.e($t).'</h2></div>';
@endphp


<div class="w-full space-y-6 p-6" x-data="{ avance: {{ ($this->filtresActifs > 2) ? 'true' : 'false' }} }">

    {{-- ===== Barre d'outils ===== --}}
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="titre-avec-barre flex items-stretch gap-3">
            <span class="w-1 rounded-full" style="background: linear-gradient(180deg, #D4A72C, #15296B)"></span>
            <div>
                <flux:heading size="xl" level="1">{{ __('Analyse et rapport') }}</flux:heading>
                <p class="mt-1 text-sm text-zinc-600">{{ now()->translatedFormat('l j F Y') }} · {{ __(':n courrier(s)', ['n' => $this->total]) }}</p>
            </div>
            @php $actif = \App\Services\EtatSysteme::planificateurActif(); @endphp
            <span class="ms-2 self-center rounded-full px-3 py-1 text-xs font-semibold" style="background: {{ $actif ? '#DCFCE7' : '#FEF3C7' }}; color: {{ $actif ? '#166534' : '#92400E' }}">
                <span class="me-1 inline-block size-1.5 rounded-full align-middle" style="background: {{ $actif ? '#16A34A' : '#F59E0B' }}"></span>{{ $actif ? __('Système opérationnel') : __('Planificateur arrêté') }}
            </span>
        </div>
        @if ($this->peutExporter())
            <flux:dropdown align="end">
                <flux:button variant="primary" icon="arrow-down-tray" icon:trailing="chevron-down" class="!bg-[#15296B] hover:!bg-[#1C3480]">{{ __('Exporter le rapport') }}</flux:button>
                <flux:menu>
                    <flux:menu.item icon="table-cells" wire:click="exporterCsv">{{ __('Excel (CSV)') }}</flux:menu.item>
                    <flux:menu.item icon="document-text" wire:click="exporterPdf">{{ __('PDF') }}</flux:menu.item>
                </flux:menu>
            </flux:dropdown>
        @endif
    </div>

    {{-- ===== Filtres de base et avancés ===== --}}
    <div class="{{ $carte }} p-4">
        <div class="flex flex-wrap items-end gap-3">
            <div class="w-48"><flux:select wire:model.live="periode" :label="__('Période')">
                <flux:select.option value="jour">{{ __('Aujourd\'hui') }}</flux:select.option>
                <flux:select.option value="semaine">{{ __('Cette semaine') }}</flux:select.option>
                <flux:select.option value="mois">{{ __('Ce mois-ci') }}</flux:select.option>
                <flux:select.option value="annee">{{ __('Cette année') }}</flux:select.option>
                <flux:select.option value="30_jours">{{ __('30 derniers jours') }}</flux:select.option>
                <flux:select.option value="3_mois">{{ __('3 derniers mois') }}</flux:select.option>
                <flux:select.option value="6_mois">{{ __('6 derniers mois') }}</flux:select.option>
                <flux:select.option value="12_mois">{{ __('12 derniers mois') }}</flux:select.option>
                <flux:select.option value="tout">{{ __('Toute la période') }}</flux:select.option>
                <flux:select.option value="perso">{{ __('Dates personnalisées') }}</flux:select.option>
            </flux:select></div>
            @if ($periode === 'perso')
                <div class="w-40"><flux:input type="date" wire:model.live="dateDebut" :label="__('Du')" /></div>
                <div class="w-40"><flux:input type="date" wire:model.live="dateFin" :label="__('Au')" /></div>
            @endif
            <div class="w-60"><flux:select wire:model.live="service" :label="__('Service')">
                <flux:select.option value="">{{ __('Tous les services') }}</flux:select.option>
                @foreach ($this->services as $s)<flux:select.option value="{{ $s->id }}">{{ $s->nom }}</flux:select.option>@endforeach
            </flux:select></div>
            <div class="w-48"><flux:select wire:model.live="sens" :label="__('Sens')">
                <flux:select.option value="">{{ __('Entrants et sortants') }}</flux:select.option>
                <flux:select.option value="entrant">{{ __('Entrants') }}</flux:select.option>
                <flux:select.option value="sortant">{{ __('Sortants') }}</flux:select.option>
            </flux:select></div>
            <div class="ms-auto flex items-center gap-2">
                <flux:button size="sm" variant="subtle" icon="adjustments-horizontal" x-on:click="avance = ! avance">
                    {{ __('Filtres avancés') }}
                    @if ($this->filtresActifs > 2)<span class="ms-1 rounded-full px-1.5 text-xs text-white" style="background:#15296B">{{ $this->filtresActifs - 2 }}</span>@endif
                </flux:button>
                @if ($this->filtresActifs)
                    <flux:button size="sm" variant="ghost" icon="x-mark" wire:click="reinitialiserFiltres">{{ __('Réinitialiser') }}</flux:button>
                @endif
            </div>
        </div>
        <div x-show="avance" x-collapse x-cloak class="mt-4 grid gap-4 border-t border-brand-border pt-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-6">
            <flux:select wire:model.live="type" :label="__('Type de document')">
                <flux:select.option value="">{{ __('Tous les types') }}</flux:select.option>
                @foreach ($this->typesDisponibles as $tp)<flux:select.option value="{{ $tp }}">{{ $tp }}</flux:select.option>@endforeach
            </flux:select>
            <flux:select wire:model.live="mode" :label="__('Mode de réception')">
                <flux:select.option value="">{{ __('Tous les modes') }}</flux:select.option>
                <flux:select.option value="depot_physique">{{ __('Dépôt physique') }}</flux:select.option>
                <flux:select.option value="email">{{ __('Email') }}</flux:select.option>
                <flux:select.option value="poste">{{ __('Poste') }}</flux:select.option>
                <flux:select.option value="fax">{{ __('Fax') }}</flux:select.option>
            </flux:select>
            <flux:select wire:model.live="priorite" :label="__('Priorité')">
                <flux:select.option value="">{{ __('Toutes les priorités') }}</flux:select.option>
                <flux:select.option value="basse">{{ __('Basse') }}</flux:select.option>
                <flux:select.option value="normale">{{ __('Normale') }}</flux:select.option>
                <flux:select.option value="haute">{{ __('Haute') }}</flux:select.option>
                <flux:select.option value="urgente">{{ __('Urgente') }}</flux:select.option>
            </flux:select>
            <flux:select wire:model.live="etape" :label="__('Étape actuelle')">
                <flux:select.option value="">{{ __('Toutes les étapes') }}</flux:select.option>
                @foreach (\App\Livewire\Backend\Statistiques::ETAPES as $cle => $e)<flux:select.option value="{{ $cle }}">{{ __($e[0]) }}</flux:select.option>@endforeach
            </flux:select>
            <flux:select wire:model.live="statut" :label="__('Statut précis')">
                <flux:select.option value="">{{ __('Tous les statuts') }}</flux:select.option>
                @foreach (\App\Models\Courrier::LIBELLES_STATUT as $cle => $libelle)<flux:select.option value="{{ $cle }}">{{ __($libelle) }}</flux:select.option>@endforeach
            </flux:select>
            <flux:select wire:model.live="confidentialite" :label="__('Confidentialité')">
                <flux:select.option value="">{{ __('Tous les niveaux') }}</flux:select.option>
                @for ($niv = 1; $niv <= \App\Models\User::niveauConfidentialiteMax(); $niv++)<flux:select.option value="{{ $niv }}">{{ __('Niveau :n', ['n' => $niv]) }}</flux:select.option>@endfor
            </flux:select>
        </div>
    </div>

    @if ($this->total === 0)
        <div class="{{ $carte }} p-10 text-center"><flux:text>{{ __('Aucun courrier sur cette période.') }}</flux:text></div>
    @else
        {{-- ===== Neuf chiffres clés ===== --}}
        @php
            $kpi = fn (string $libelle, $valeur, string $note, string $couleur) => '<div class="'.$carte.' p-4" style="border-inline-start: 4px solid '.$couleur.'">'
                .'<p class="text-[11px] font-medium uppercase tracking-wider text-zinc-600">'.e($libelle).'</p>'
                .'<p class="mt-1 text-3xl font-semibold tabular-nums" style="color:'.$couleur.'">'.e((string) $valeur).'</p>'
                .'<p class="mt-1 truncate text-xs text-zinc-600">'.e($note).'</p></div>';
        @endphp
        <div class="grid grid-cols-2 gap-4 md:grid-cols-3 xl:grid-cols-5">
            {!! $kpi(__('Total courriers'), $ch['total'], __('sur la période'), $marine) !!}
            {!! $kpi(__('Courriers reçus'), $ch['recus'], __('entrants'), $bleu) !!}
            {!! $kpi(__('Courriers sortants'), $ch['sortants'], __('envoyés'), $or) !!}
            {!! $kpi(__('En retard'), $ch['retard'], __('échéance dépassée'), $ch['retard'] ? $rouge : $vert) !!}
            {!! $kpi(__('En attente'), $ch['attente'], __('transfert ou information'), $ambre) !!}
        </div>
        <div class="grid grid-cols-2 gap-4 xl:grid-cols-4">
            {!! $kpi(__('Délai moyen de traitement'), $d['jours'] !== null ? $d['jours'].' j' : '—', $d['tauxRespect'] !== null ? __(':n % dans les délais', ['n' => $d['tauxRespect']]) : __('aucun courrier clôturé'), $marine) !!}
            {!! $kpi(__('Terminés cette semaine'), $ch['terminesSemaine'], __('clôturés depuis lundi'), $vert) !!}
            {!! $kpi(__('Courriers urgents'), $ch['urgents'], __('encore ouverts'), $ch['urgents'] ? $rouge : $vert) !!}
            {!! $kpi(__('Total archivés'), $ch['archives'], __('conservés'), $ardoise) !!}
        </div>

        {{-- ===== Comparaison : tous les graphiques, chacun dans sa forme ===== --}}
        <section>
            {!! $titre(__('Comparaison')) !!}
            @php $graphiques = $this->graphiques; @endphp
            @if ($graphiques === [])
                <div class="{{ $carte }} p-6"><flux:text>{{ __('Aucune donnée à comparer sur la période.') }}</flux:text></div>
            @else
                <div class="grid gap-4 xl:grid-cols-2">
                    @foreach ($graphiques as $g)
                        @php
                            $donnees = $g['donnees']; $unite = $g['unite'];
                            $maxi = max(1, max($donnees));
                            $somme = max(1, array_sum($donnees));
                            $fmt = fn ($v) => $unite === 'j' ? rtrim(rtrim(number_format($v, 1, ',', ''), '0'), ',').' j' : (string) $v;
                        @endphp
                        <div class="{{ $carte }} p-6">
                            <h3 class="text-xs font-semibold uppercase tracking-wider text-black">{{ __($g['titre']) }}</h3><span class="mb-1 mt-1 block h-0.5 w-10 rounded" style="background: linear-gradient(90deg, #15296B, #D4A72C)"></span>

                            @if ($g['forme'] === 'anneau')
                                @php
                                    $cumul = 0; $arcs = [];
                                    foreach ($donnees as $v) { $arcs[] = $teintes[count($arcs) % 8].' '.round(360 * $cumul / $somme, 2).'deg '.round(360 * ($cumul += $v) / $somme, 2).'deg'; }
                                @endphp
                                <div class="mt-4 flex flex-wrap items-center gap-6">
                                    <div class="relative size-40 shrink-0">
                                        <div class="size-full rounded-full" style="background: conic-gradient({{ implode(', ', $arcs) }}); mask: radial-gradient(circle, transparent 50px, #000 51px); -webkit-mask: radial-gradient(circle, transparent 50px, #000 51px)"></div>
                                        <div class="absolute inset-0 flex flex-col items-center justify-center"><span class="text-2xl font-semibold tabular-nums">{{ $somme }}</span><span class="text-xs text-zinc-600">{{ __('au total') }}</span></div>
                                    </div>
                                    <ul class="min-w-48 flex-1 space-y-2 text-sm">
                                        @foreach ($donnees as $libelle => $v)
                                            <li class="flex items-center justify-between gap-3"><span class="flex min-w-0 items-center gap-2"><span class="size-3 shrink-0 rounded-full" style="background: {{ $teintes[$loop->index % 8] }}"></span><span class="truncate" title="{{ $libelle }}">{{ $libelle }}</span></span><strong class="whitespace-nowrap tabular-nums">{{ $v }} · {{ round(100 * $v / $somme) }} %</strong></li>
                                        @endforeach
                                    </ul>
                                </div>
                            @else
                                <ul class="mt-4 space-y-3">
                                    @foreach ($donnees as $libelle => $v)
                                        <li class="grid grid-cols-[10rem_1fr_3.5rem] items-center gap-3 text-sm"><span class="truncate" title="{{ $libelle }}">{{ $libelle }}</span><div class="h-3 rounded-full bg-zinc-100"><div class="h-3 rounded-full" style="width: {{ max(2, 100 * $v / $maxi) }}%; background: {{ $marine }}"></div></div><span class="text-right font-semibold tabular-nums">{{ $fmt($v) }}</span></li>
                                    @endforeach
                                </ul>
                                @if ($unite === 'j')
                                    <p class="mt-3 text-xs text-zinc-600">{{ __('Moyenne de chaque service, en jours, sur ses courriers clôturés.') }}</p>
                                @endif
                            @endif
                        </div>
                    @endforeach
                </div>
            @endif
        </section>
    @endif
</div>
