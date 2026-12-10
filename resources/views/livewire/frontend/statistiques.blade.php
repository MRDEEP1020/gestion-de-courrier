{{-- Affiche l'analyse : neuf chiffres clés, l'évolution par mois puis les comparaisons en barres ou en anneau. --}}
@php
    $carte = 'rounded-2xl border border-brand-border bg-white dark:border-zinc-800 dark:bg-zinc-900';
    $ch = $this->chiffres;
    $d = $this->delais;
@endphp


<div class="w-full space-y-6" x-data="{ avance: {{ ($this->filtresActifs > 2) ? 'true' : 'false' }} }">

    <x-page-titre :titre="__('Analyse et rapport')" />

    {{-- ===== Barre d'outils ===== --}}
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-wrap items-center gap-3">
            <div>
                <p class="mt-1 text-sm text-zinc-600">{{ now()->translatedFormat('l j F Y') }} · {{ __(':n courrier(s)', ['n' => $this->total]) }}</p>
            </div>
            @php $actif = \App\Services\EtatSysteme::planificateurActif(); @endphp
            <span class="ms-2 self-center rounded-full px-3 py-1 text-xs font-semibold" style="background: {{ $actif ? '#DCFCE7' : '#FEF3C7' }}; color: {{ $actif ? '#166534' : '#92400E' }}">
                <span class="me-1 inline-block size-1.5 rounded-full align-middle" style="background: {{ $actif ? '#16A34A' : '#F59E0B' }}"></span>{{ $actif ? __('Système opérationnel') : __('Planificateur arrêté') }}
            </span>
        </div>
        @if ($this->peutExporter())
            <flux:dropdown align="end">
                <flux:button variant="primary" icon="arrow-down-tray" icon:trailing="chevron-down">{{ __('Exporter le rapport') }}</flux:button>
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
                    @if ($this->filtresActifs > 2)<span class="ms-1 rounded-full px-1.5 text-xs text-white" style="background: var(--color-brand-accent)">{{ $this->filtresActifs - 2 }}</span>@endif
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
        <div class="grid grid-cols-2 gap-4 md:grid-cols-3 xl:grid-cols-5">
            <x-dashboard.chiffre couleur="bleu" icone="inbox-stack" :libelle="__('Total courriers')" :valeur="$ch['total']" :note="__('sur la période')" />
            <x-dashboard.chiffre couleur="ciel" icone="inbox-arrow-down" :libelle="__('Courriers reçus')" :valeur="$ch['recus']" :note="__('entrants')" />
            <x-dashboard.chiffre couleur="violet" icone="arrow-up-on-square" :libelle="__('Courriers sortants')" :valeur="$ch['sortants']" :note="__('envoyés')" />
            <x-dashboard.chiffre couleur="rouge" icone="exclamation-triangle" :libelle="__('En retard')" :valeur="$ch['retard']" :note="__('échéance dépassée')" />
            <x-dashboard.chiffre couleur="ambre" icone="clock" :libelle="__('En attente')" :valeur="$ch['attente']" :note="__('transfert ou information')" />
        </div>
        <div class="grid grid-cols-2 gap-4 xl:grid-cols-4">
            <x-dashboard.chiffre couleur="turquoise" icone="chart-bar" :libelle="__('Délai moyen de traitement')" :valeur="$d['jours'] !== null ? $d['jours'].' j' : '—'"
                :note="$d['tauxRespect'] !== null ? __(':n % dans les délais', ['n' => $d['tauxRespect']]) : __('aucun courrier clôturé')" />
            <x-dashboard.chiffre couleur="vert" icone="check-circle" :libelle="__('Terminés cette semaine')" :valeur="$ch['terminesSemaine']" :note="__('clôturés depuis lundi')" />
            <x-dashboard.chiffre couleur="rose" icone="bolt" :libelle="__('Courriers urgents')" :valeur="$ch['urgents']" :note="__('encore ouverts')" />
            <x-dashboard.chiffre couleur="gris" icone="archive-box" :libelle="__('Total archivés')" :valeur="$ch['archives']" :note="__('conservés')" />
        </div>

        {{-- ===== Évolution par mois ===== --}}
        @php
            // Douze mois d'affilée jusqu'au dernier mois ayant des courriers, les mois vides à zéro.
            $parMois = $this->parMois;
            $periodes = $parMois === [] ? [] : collect(range(11, 0))->map(function (int $recul) use ($parMois) {
                $mois = \Carbon\CarbonImmutable::createFromFormat('!Y-m', max(array_keys($parMois)))->subMonths($recul);
                $v = $parMois[$mois->format('Y-m')] ?? ['entrant' => 0, 'sortant' => 0];

                return ['court' => ucfirst($mois->translatedFormat('M')), 'libelle' => ucfirst($mois->translatedFormat('F Y')), 'valeurs' => [$v['entrant'], $v['sortant']]];
            })->all();
        @endphp
        @if ($periodes !== [])
            <x-graphique.carte :titre="__('Courriers enregistrés par mois')" :precision="__('Entrants et sortants, sur les douze derniers mois de la période')">
                <x-graphique.colonnes :periodes="$periodes" :series="[__('Entrants'), __('Sortants')]" />
            </x-graphique.carte>
        @endif

        {{-- ===== Comparaison : tous les graphiques, chacun dans sa forme ===== --}}
        <section>
            <h2 class="mb-4 text-lg font-semibold text-zinc-800 dark:text-white/90">{{ __('Comparaison') }}</h2>
            @php $graphiques = $this->graphiques; @endphp
            @if ($graphiques === [])
                <div class="{{ $carte }} p-6"><flux:text>{{ __('Aucune donnée à comparer sur la période.') }}</flux:text></div>
            @else
                <div class="grid gap-4 md:gap-6 xl:grid-cols-2">
                    @foreach ($graphiques as $g)
                        <x-graphique.carte wire:key="graphe-{{ $loop->index }}-{{ \Illuminate\Support\Str::slug($g['titre']) }}" :titre="__($g['titre'])"
                            :precision="$g['unite'] === 'j' ? __('Moyenne de chaque service, en jours, sur ses courriers clôturés.') : null">
                            @if ($g['forme'] === 'anneau')
                                <x-graphique.anneau :donnees="$g['donnees']" />
                            @else
                                <x-graphique.barres :donnees="$g['donnees']" :unite="$g['unite']" />
                            @endif
                        </x-graphique.carte>
                    @endforeach
                </div>
            @endif
        </section>
    @endif
</div>
