{{-- Affiche le moniteur d'erreurs : chiffres, recherche, niveau et tableau des exceptions. --}}
@php
    $carte = 'rounded-2xl border border-brand-border bg-white shadow-sm dark:border-zinc-700 dark:bg-zinc-900';
    $kpis = [
        [__('Total'), $this->chiffres['total'], 'border-t-purple-500', ''],
        [__('Aujourd\'hui'), $this->chiffres['aujourdhui'], 'border-t-amber-500', 'text-amber-600'],
        [__('Serveur 5xx'), $this->chiffres['serveur'], 'border-t-red-500', 'text-red-600'],
        [__('Client 4xx'), $this->chiffres['client'], 'border-t-sky-500', 'text-sky-600'],
    ];
@endphp

<section class="w-full space-y-6">
    <div class="flex items-start justify-between gap-4">
        <div class="border-s-4 border-brand-accent ps-3">
            <flux:heading level="1">{{ __('Moniteur d\'erreurs') }}</flux:heading>
            <flux:subheading>{{ __('Exceptions et erreurs HTTP enregistrées sur la plateforme') }}</flux:subheading>
        </div>
        @if ($this->chiffres['total'] > 0)
            <flux:button variant="danger" wire:click="vider" wire:confirm="{{ __('Vider tout le journal des erreurs ?') }}">{{ __('Vider') }}</flux:button>
        @endif
    </div>

    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        @foreach ($kpis as [$libelle, $valeur, $bordure, $couleur])
            <div class="{{ $carte }} border-t-4 {{ $bordure }} p-5 text-center">
                <div class="text-3xl font-bold {{ $couleur }}">{{ $valeur }}</div>
                <div class="mt-2 text-xs font-medium uppercase tracking-wide text-zinc-500">{{ $libelle }}</div>
            </div>
        @endforeach
    </div>

    {{-- Maintenance sans terminal (utile en ligne) : chaque bouton lance une liste fixe de commandes. --}}
    @if ($this->peutMaintenir())
        @php
            $actions = [
                'caches' => ['arrow-path', __('Après une mise à jour du code, ou si une page affiche encore l\'ancienne version.'), __('Vider les caches de configuration, de routes, de vues et d\'événements ?')],
                'vues' => ['code-bracket', __('Recompile toutes les pages d\'avance : évite les erreurs « rename… Access is denied » et accélère le premier affichage.'), __('Recompiler toutes les vues ?')],
                'optimiser' => ['bolt', __('En ligne seulement, après chaque mise à jour : met la configuration, les routes et les vues en cache pour aller plus vite.'), __('Optimiser l\'application pour la production ?')],
                'donnees' => ['circle-stack', __('Efface les données gardées en cache : les statistiques se recalculent, les blocages de connexion sont levés et les workers redémarrent.'), __('Vider le cache des données ? Les statistiques seront recalculées et les blocages de connexion levés.')],
                'workers' => ['cpu-chip', __('Après une mise à jour du code : les workers finissent leur tâche puis repartent avec le nouveau code.'), __('Redémarrer les workers de la file d\'attente ?')],
                'ocr' => ['document-magnifying-glass', trans_choice(':n document attend son OCR (jamais lancé, échoué ou bloqué).|:n documents attendent leur OCR (jamais lancé, échoué ou bloqué).', $this->ocrEnAttente, ['n' => $this->ocrEnAttente]), __('Relancer l\'OCR de tous les documents en attente ?')],
                'relancer' => ['play', __('Remet dans la file toutes les tâches qui ont échoué (OCR, e-mails, notifications…).'), __('Relancer toutes les tâches en échec ?')],
                'purger' => ['trash', __('Efface définitivement la liste des tâches en échec.'), __('Supprimer définitivement toutes les tâches en échec ?')],
            ];
        @endphp
        <div class="{{ $carte }} space-y-4 p-5">
            <div>
                <flux:heading size="lg">{{ __('Maintenance') }}</flux:heading>
                <flux:subheading>{{ __('Les commandes d\'entretien de l\'application, sans terminal.') }} {{ trans_choice(':n tâche en échec.|:n tâches en échec.', $this->tachesEnEchec, ['n' => $this->tachesEnEchec]) }}</flux:subheading>
            </div>
            <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                @foreach ($actions as $cle => [$icone, $aide, $confirmation])
                    @php
                        $inactif = ($cle === 'optimiser' && ! app()->isProduction()) || (in_array($cle, ['relancer', 'purger'], true) && $this->tachesEnEchec === 0)
                            || ($cle === 'ocr' && $this->ocrEnAttente === 0);
                    @endphp
                    <div class="flex flex-col gap-2 rounded-xl border border-brand-border p-3 dark:border-zinc-700">
                        <flux:button size="sm" :icon="$icone" :variant="$cle === 'purger' ? 'danger' : 'outline'" :disabled="$inactif"
                            wire:click="maintenance('{{ $cle }}')" wire:confirm="{{ $confirmation }}" wire:loading.attr="disabled" wire:target="maintenance">
                            {{ __(\App\Livewire\Backend\MoniteurErreurs::MAINTENANCE[$cle][0]) }}
                        </flux:button>
                        <flux:text class="text-xs">{{ $aide }}</flux:text>
                    </div>
                @endforeach
            </div>
            <div wire:loading wire:target="maintenance" class="text-sm text-zinc-500">{{ __('Exécution en cours…') }}</div>
            @if ($resultatMaintenance !== '')
                <pre class="max-h-56 overflow-auto rounded-lg bg-zinc-100 p-3 text-xs dark:bg-zinc-800">{{ $resultatMaintenance }}</pre>
            @endif
        </div>
    @endif

    <div class="flex flex-wrap gap-3">
        <div class="min-w-0 flex-1">
            <flux:input wire:model.live.debounce.400ms="recherche" icon="magnifying-glass" :placeholder="__('Rechercher message, classe, URL…')" clearable />
        </div>
        <div class="w-full sm:w-52">
            <flux:select wire:model.live="niveau">
                <flux:select.option value="">{{ __('Tous niveaux') }}</flux:select.option>
                <flux:select.option value="serveur">{{ __('Serveur 5xx') }}</flux:select.option>
                <flux:select.option value="client">{{ __('Client 4xx') }}</flux:select.option>
            </flux:select>
        </div>
    </div>

    <div class="{{ $carte }} overflow-x-auto">
        <table class="w-full text-sm">
            <thead>
                <tr class="border-b border-brand-border bg-brand-surface-soft text-left text-xs font-semibold uppercase tracking-wide text-zinc-500">
                    <th class="px-5 py-3">{{ __('Code') }}</th>
                    <th class="px-5 py-3">{{ __('Exception') }}</th>
                    <th class="px-5 py-3">{{ __('Message') }}</th>
                    <th class="px-5 py-3">{{ __('URL') }}</th>
                    <th class="px-5 py-3">{{ __('Date') }}</th>
                    <th class="px-5 py-3"></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($this->erreurs as $erreur)
                    <tr wire:key="erreur-{{ $erreur->id }}" class="border-b border-brand-border last:border-0 hover:bg-brand-surface-soft">
                        <td class="px-5 py-3">
                            <span class="rounded-full px-3 py-1 text-xs font-semibold {{ $erreur->estServeur() ? 'bg-red-100 text-red-700' : 'bg-sky-100 text-sky-700' }}">{{ $erreur->code }}</span>
                        </td>
                        <td class="px-5 py-3 font-mono text-xs">{{ $erreur->exception }}</td>
                        <td class="max-w-md truncate px-5 py-3" title="{{ $erreur->message }}">{{ $erreur->message }}</td>
                        <td class="px-5 py-3 text-zinc-500">{{ $erreur->url }}</td>
                        <td class="whitespace-nowrap px-5 py-3 text-zinc-500">{{ $erreur->created_at?->format('d/m H:i') }}</td>
                        <td class="px-5 py-3 text-right">
                            <flux:button size="sm" wire:click="voir({{ $erreur->id }})">{{ __('Détails') }} →</flux:button>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="px-5 py-10 text-center text-zinc-500">{{ __('Aucune erreur enregistrée.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{ $this->erreurs->links() }}

    <flux:modal name="detail-erreur" class="w-full max-w-3xl">
        @if ($erreur = $this->detail)
            <div class="space-y-4">
                <flux:heading size="lg">{{ $erreur->exception }} · {{ $erreur->code }}</flux:heading>
                <flux:text class="break-words font-medium">{{ $erreur->message }}</flux:text>
                @php
                    $origine = $erreur->origine();
                @endphp
                <div @class(['rounded-lg p-3 text-sm', 'bg-amber-50 text-amber-900 dark:bg-amber-950 dark:text-amber-200' => $origine, 'bg-zinc-100 text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300' => ! $origine])>
                    <div class="font-semibold">{{ __('Origine dans le code') }}</div>
                    @if ($origine)
                        <div class="mt-1 break-all font-mono text-xs">{{ $origine }}</div>
                        <div class="mt-1 text-xs">{{ __('C\'est ce fichier, à cette ligne, qu\'il faut regarder pour corriger l\'erreur.') }}</div>
                    @else
                        <div class="mt-1 text-xs">{{ __('Aucune : l\'erreur ne passe pas par le code de GEC (Laravel, serveur, fichiers, droits d\'accès…). Lisez le message ci-dessus.') }}</div>
                    @endif
                </div>
                <dl class="grid gap-3 text-sm sm:grid-cols-2">
                    <div><dt class="text-zinc-500">{{ __('Requête') }}</dt><dd>{{ $erreur->methode }} {{ $erreur->url }}</dd></div>
                    <div><dt class="text-zinc-500">{{ __('Date') }}</dt><dd>{{ $erreur->created_at?->format('d/m/Y H:i:s') }}</dd></div>
                    <div><dt class="text-zinc-500">{{ __('Utilisateur') }}</dt><dd>{{ $erreur->utilisateur?->name ?? __('Non connecté') }}</dd></div>
                    <div><dt class="text-zinc-500">{{ __('Adresse IP') }}</dt><dd>{{ $erreur->ip ?: '—' }}</dd></div>
                    <div class="sm:col-span-2"><dt class="text-zinc-500">{{ __('Fichier') }}</dt><dd class="break-all font-mono text-xs">{{ $erreur->fichier ?: '—' }}</dd></div>
                </dl>
                @if ($erreur->trace)
                    <pre class="max-h-72 overflow-auto rounded-lg bg-zinc-100 p-3 text-xs dark:bg-zinc-800">{{ $erreur->trace }}</pre>
                @endif
            </div>
        @endif
    </flux:modal>
</section>
