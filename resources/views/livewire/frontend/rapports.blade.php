{{-- Permet de choisir un rapport et ses critères, puis de générer le PDF. --}}
@php
    $carte = 'rounded-2xl border border-brand-border bg-white dark:border-zinc-800 dark:bg-zinc-900';
    $actuel = \App\Livewire\Backend\Rapports::RAPPORTS[$rapport] ?? \App\Livewire\Backend\Rapports::RAPPORTS['liste'];
    $courriers = $this->famille() === 'courriers';
@endphp

<div class="w-full space-y-6">
    <x-page-titre :titre="__('Rapports').' · '.__(\App\Livewire\Backend\Rapports::FAMILLES[$categorie])" />

    <div class="flex items-stretch gap-3">
        <div>
            <p class="mt-1 text-sm text-zinc-600">{{ __('Générez des rapports détaillés selon vos critères.') }}</p>
        </div>
    </div>

    <div class="{{ $carte }} overflow-hidden">
        <div class="flex items-center justify-between gap-3 border-b border-brand-border px-6 py-4">
            <p class="text-sm">{{ __($actuel[1]) }}</p>
            <span class="rounded-full bg-brand-accent-pale px-2.5 py-0.5 text-xs font-medium text-brand-accent">{{ __($actuel[0]) }}</span>
        </div>

        <div class="grid gap-4 p-6 md:grid-cols-2">
            <div class="md:col-span-2">
                <flux:select wire:model.live="rapport" :label="__('Rapport')">
                    @foreach (collect(\App\Livewire\Backend\Rapports::RAPPORTS)->where(2, $categorie) as $cle => [$nom])
                        <flux:select.option value="{{ $cle }}">{{ __($nom) }}</flux:select.option>
                    @endforeach
                </flux:select>
            </div>
            {{-- En attente / en retard : situation du jour, sans période (sinon les courriers reçus avant la période étaient cachés). --}}
            @if ($this->situationDuJour)
                <div class="flex items-start gap-2 rounded-lg border border-brand-border bg-brand-surface-soft px-4 py-3 text-sm md:col-span-2">
                    <flux:icon.information-circle class="mt-0.5 size-4 shrink-0 text-brand-accent" />
                    <span>{{ __('Situation à ce jour : tous les courriers concernés, quelle que soit leur date de réception.') }}</span>
                </div>
            @else
                <flux:input type="date" wire:model.live="dateDebut" :label="__('Date début')" />
                <flux:input type="date" wire:model.live="dateFin" :label="__('Date fin')" />
            @endif
            <flux:select wire:model.live="service" :label="__('Service')">
                <flux:select.option value="">{{ __('Tous les services') }}</flux:select.option>
                @foreach ($this->services as $s)<flux:select.option value="{{ $s->id }}">{{ $s->nom }}</flux:select.option>@endforeach
            </flux:select>
            @if ($courriers)
                <flux:select wire:model.live="sens" :label="__('Sens')">
                    <flux:select.option value="">{{ __('Entrants et sortants') }}</flux:select.option>
                    <flux:select.option value="entrant">{{ __('Entrants') }}</flux:select.option>
                    <flux:select.option value="sortant">{{ __('Sortants') }}</flux:select.option>
                </flux:select>
                <flux:select wire:model.live="type" :label="__('Type de document')">
                    <flux:select.option value="">{{ __('Tous les types') }}</flux:select.option>
                    @foreach ($this->typesDisponibles as $t)<flux:select.option value="{{ $t }}">{{ $t }}</flux:select.option>@endforeach
                </flux:select>
                <flux:select wire:model.live="statut" :label="__('Statut')">
                    <flux:select.option value="">{{ __('Tous les statuts') }}</flux:select.option>
                    @foreach (\App\Models\Courrier::LIBELLES_STATUT as $v => $l)<flux:select.option value="{{ $v }}">{{ __($l) }}</flux:select.option>@endforeach
                </flux:select>
                <flux:select wire:model.live="confidentialite" :label="__('Confidentialité')">
                    <flux:select.option value="">{{ __('Tous les niveaux') }}</flux:select.option>
                    @foreach (range(1, \App\Models\User::niveauConfidentialiteMax()) as $n)<flux:select.option value="{{ $n }}">{{ __('Niveau') }} {{ $n }}</flux:select.option>@endforeach
                </flux:select>
            @endif

            @if ($courriers || $categorie === 'affectations')
                <flux:select wire:model.live="priorite" :label="__('Priorité')">
                    <flux:select.option value="">{{ __('Toutes les priorités') }}</flux:select.option>
                    @foreach (['basse' => 'Basse', 'normale' => 'Normale', 'haute' => 'Haute', 'urgente' => 'Urgente'] as $v => $l)
                        <flux:select.option value="{{ $v }}">{{ __($l) }}</flux:select.option>
                    @endforeach
                </flux:select>
            @endif

            @if ($categorie === 'transferts')
                <flux:select wire:model.live="statut" :label="__('Statut')">
                    <flux:select.option value="">{{ __('Tous les statuts') }}</flux:select.option>
                    <flux:select.option value="en_attente">{{ __('En attente') }}</flux:select.option>
                    <flux:select.option value="accepte">{{ __('Accepté') }}</flux:select.option>
                    <flux:select.option value="refuse">{{ __('Refusé') }}</flux:select.option>
                </flux:select>
            @elseif ($categorie === 'decharges' && in_array($rapport, ['emprunts', 'emprunts_ouverts'], true))
                <flux:select wire:model.live="statut" :label="__('Retour de l\'original')">
                    <flux:select.option value="">{{ __('Rendus et non rendus') }}</flux:select.option>
                    <flux:select.option value="rendu">{{ __('Rendus') }}</flux:select.option>
                    <flux:select.option value="non_rendu">{{ __('Non rendus') }}</flux:select.option>
                </flux:select>
            @elseif ($categorie === 'decharges')
                {{-- Filtres de la décharge de remise, lus sur les colonnes du PDF : original papier, signature, personne. --}}
                <flux:select wire:model.live="remis" :label="__('Original papier')">
                    <flux:select.option value="">{{ __('Remis et à remettre') }}</flux:select.option>
                    <flux:select.option value="oui">{{ __('Remis') }}</flux:select.option>
                    <flux:select.option value="non">{{ __('À remettre') }}</flux:select.option>
                </flux:select>
                <flux:select wire:model.live="signe" :label="__('Signature de la réception')">
                    <flux:select.option value="">{{ __('Signées et non signées') }}</flux:select.option>
                    <flux:select.option value="oui">{{ __('Signées') }}</flux:select.option>
                    <flux:select.option value="non">{{ __('Non signées') }}</flux:select.option>
                </flux:select>
            @elseif ($categorie === 'dossiers')
                <flux:select wire:model.live="statut" :label="__('Statut du dossier')">
                    <flux:select.option value="">{{ __('Tous les statuts') }}</flux:select.option>
                    @foreach ($this->statutsDossier as $v)<flux:select.option value="{{ $v }}">{{ ucfirst($v) }}</flux:select.option>@endforeach
                </flux:select>
                <flux:select wire:model.live="dossier" :label="__('Dossier parent')">
                    <flux:select.option value="">{{ __('Tous les dossiers') }}</flux:select.option>
                    @foreach ($this->dossiersDisponibles as $d)<flux:select.option value="{{ $d->id }}">{{ $d->nom }}</flux:select.option>@endforeach
                </flux:select>
            @endif

            @if (in_array($categorie, ['transferts', 'affectations'], true) || ($categorie === 'decharges' && ! in_array($rapport, ['emprunts', 'emprunts_ouverts'], true)))
                <flux:select wire:model.live="personne" :label="match ($categorie) { 'transferts' => __('Transféré par'), 'decharges' => __('Acceptée par'), default => __('Affecté par') }">
                    <flux:select.option value="">{{ __('Tous') }}</flux:select.option>
                    @foreach ($this->utilisateurs as $u)<flux:select.option value="{{ $u->id }}">{{ $u->name }}</flux:select.option>@endforeach
                </flux:select>
            @endif
        </div>

        <div class="flex flex-wrap items-center justify-between gap-3 border-t border-brand-border bg-brand-surface-soft px-6 py-4">
            <p class="text-sm"><span class="text-lg font-bold text-brand-accent">{{ $this->total }}</span> {{ __('ligne(s) correspondent à ces critères') }}</p>
            <div class="flex flex-wrap items-center gap-2">
                <flux:button variant="subtle" icon="arrow-path" wire:click="reinitialiserFiltres">{{ __('Réinitialiser') }}</flux:button>
                <flux:button icon="table-cells" wire:click="exporterCsv">{{ __('Excel (CSV)') }}</flux:button>
                {{-- Ouvre le PDF dans un nouvel onglet, sur sa propre adresse : F5 le régénère avec les données du moment. --}}
                <flux:button variant="primary" icon="document-text" :href="$this->adressePdf" target="_blank">{{ __('Générer le PDF') }}</flux:button>
            </div>
        </div>
    </div>
    {{-- Aperçu chiffré du rapport choisi, avec les filtres en cours, avant de le générer. --}}
    @if ($this->total > 0)
        @php
            // Reprend la couleur de chaque total du PDF, avec une icône par couleur.
            $teintes = ['#16A34A' => ['vert', 'check-circle'], '#F59E0B' => ['ambre', 'clock'], '#DC2626' => ['rouge', 'exclamation-triangle'], '#B45309' => ['orange', 'arrow-path']];
        @endphp
        <div class="grid grid-cols-2 gap-4 md:gap-6 md:grid-cols-3 xl:grid-cols-5">
            @foreach ($this->chiffres as [$libelle, $valeur, $hex])
                @php
                    [$teinte, $icone] = $teintes[strtoupper((string) $hex)] ?? ($loop->first ? ['bleu', 'inbox-stack'] : ($loop->iteration % 2 ? ['violet', 'chart-bar'] : ['ciel', 'chart-pie']));
                @endphp
                <x-dashboard.chiffre wire:key="chiffre-{{ $rapport }}-{{ $loop->index }}" :couleur="$teinte" :icone="$icone" :libelle="$libelle" :valeur="$valeur" />
            @endforeach
        </div>

        <div class="grid gap-4 md:gap-6 xl:grid-cols-2">
            @foreach ($this->graphiques as $g)
                <x-graphique.carte wire:key="graphe-{{ $rapport }}-{{ $loop->index }}" :titre="$g['titre']"
                    :precision="$this->total > \App\Livewire\Backend\Rapports::LIMITE_PDF ? __('Sur les :n premières lignes.', ['n' => \App\Livewire\Backend\Rapports::LIMITE_PDF]) : null">
                    @if ($g['forme'] === 'anneau')
                        <x-graphique.anneau :donnees="$g['donnees']" />
                    @else
                        <x-graphique.barres :donnees="$g['donnees']" />
                    @endif
                </x-graphique.carte>
            @endforeach
        </div>
    @endif
</div>
