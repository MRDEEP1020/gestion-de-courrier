<div>
    <flux:breadcrumbs>
        <flux:breadcrumbs.item href="{{ route('dashboard') }}" icon="home" wire:navigate></flux:breadcrumbs.item>
        <flux:breadcrumbs.item>{{ __('Courriers') }}</flux:breadcrumbs.item>
        <flux:breadcrumbs.item>{{ __('Numérisation & OCR') }}</flux:breadcrumbs.item>
    </flux:breadcrumbs>

    {{-- Affiche l'en-tête de page comme celui de la page des utilisateurs : icône ronde et titre. --}}
    <div class="mt-3 flex flex-wrap items-start justify-between gap-4">
        <div class="flex items-center gap-3">
            <div class="flex size-11 shrink-0 items-center justify-center rounded-full bg-brand-accent text-white">
                {{-- Utilise la même icône que la barre latérale. --}}
                <flux:icon.camera class="size-5" />
            </div>
            <div>
                <flux:heading level="1">{{ __('Numérisation & OCR') }}</flux:heading>
                <flux:subheading>{{ __('Scannez d\'abord le document - le système extrait ce qu\'il peut (numéro de tampon, date) pendant que vous continuez ; vous confirmerez l\'enregistrement juste après.') }}</flux:subheading>
            </div>
        </div>
    </div>

    {{-- ===== Carte « Numériser un document » ===== --}}
    <div class="mt-6 rounded-2xl border border-brand-border bg-white p-4 shadow-sm dark:border-zinc-700 dark:bg-zinc-900">
        <flux:heading level="2">{{ __('Numériser un document') }}</flux:heading>

        {{-- Masque aussi la carte pendant le chargement, car l'initialisation est asynchrone. --}}
        <form wire:submit="numeriser" class="mt-4 space-y-4" x-show="!surveillanceActive" x-data="{ surveillanceActive: false }" x-on:scan-watcher-etat.window="surveillanceActive = ['chargement', 'en_surveillance'].includes($event.detail.etat)">
            <flux:input type="file" wire:model="document" :label="__('Document (PDF, JPG, PNG, TIFF - 20 Mo max)')" />

            <flux:button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="document,numeriser">
                {{ __('Numériser') }}
            </flux:button>
        </form>
    </div>

    @assets
        @vite('resources/js/scan-watcher.js')
    @endassets

    {{-- ===== Carte « Importer automatiquement depuis un dossier » ===== --}}
    {{-- Importe seulement, la configuration du dossier se faisant dans l'administration. --}}
    <div
        class="mt-6 rounded-2xl border border-brand-border bg-white p-4 shadow-sm dark:border-zinc-700 dark:bg-zinc-900"
        x-data="surveillanceDossier()"
        x-effect="window.dispatchEvent(new CustomEvent('scan-watcher-etat', { detail: { etat } }))"
        data-mode="execution"
        data-msg-erreur-acces="{{ __('Impossible d\'accéder à ce dossier.') }}"
        data-msg-acces-refuse="{{ __('Accès au dossier refusé.') }}"
        data-msg-droits-perdus="{{ __('Vous n\'êtes plus autorisé à numériser - surveillance en pause.') }}"
        data-msg-erreur-temporaire="{{ __('Échec temporaire - nouvel essai au prochain cycle.') }}"
        data-label-importe="{{ __('Importé') }}"
        data-label-rejete="{{ __('Rejeté') }}"
        data-label-attente="{{ __('En attente') }}"
        data-label-reessai="{{ __('Nouvel essai...') }}"
    >
        {{-- Utilise une vraie entrée de fichier cachée, car l'envoi direct depuis le script restait bloqué. --}}
        {{-- Utilise un identifiant plutôt qu'une référence, qui restait indéfinie. --}}
        <input type="file" wire:model="document" id="scan-watcher-entree-cachee" class="hidden" tabindex="-1" aria-hidden="true">

        <flux:heading level="2">{{ __('Import automatique depuis le dossier surveillé') }}</flux:heading>
        <flux:subheading>
            {{ __('Chaque nouveau document déposé dans le dossier de scan de ce poste est envoyé automatiquement, sans recharger la page.') }}
        </flux:subheading>

        <template x-if="etat === 'non_pris_en_charge'">
            <flux:callout variant="secondary" class="mt-4" icon="exclamation-triangle">
                {{ __('Cette fonctionnalité nécessite Google Chrome ou Microsoft Edge sur ordinateur (non disponible sur Firefox/Safari, ni sur mobile).') }}
            </flux:callout>
        </template>

        <template x-if="etat === 'non_configure'">
            <flux:text class="mt-4 text-sm text-zinc-500">
                {{ __('L\'import automatique n\'est pas activé sur ce poste.') }}
                @if (auth()->user()->hasPrivilege('administration.dossier_surveille'))
                    <flux:link :href="route('admin.dossier-surveille')" wire:navigate>{{ __('Le configurer') }}</flux:link>
                @else
                    {{ __('Demandez à un administrateur de le configurer.') }}
                @endif
            </flux:text>
        </template>

        {{-- Redonne l'accès au dossier en un clic, sans reconfigurer. --}}
        <template x-if="etat === 'a_reprendre'">
            <div class="mt-4 flex items-center gap-3">
                <flux:text x-text="nomDossier"></flux:text>
                <flux:button variant="primary" size="sm" icon="folder-open" x-on:click="reprendre()">{{ __('Autoriser l\'import automatique') }}</flux:button>
            </div>
        </template>

        <template x-if="etat === 'en_pause_erreur'">
            <flux:callout variant="danger" class="mt-4" icon="exclamation-triangle">
                <flux:callout.heading>{{ __('Surveillance interrompue') }}</flux:callout.heading>
                <flux:callout.text x-text="messageErreur"></flux:callout.text>
                <x-slot name="actions">
                    <flux:button size="sm" x-on:click="reprendre()">{{ __('Réessayer') }}</flux:button>
                </x-slot>
            </flux:callout>
        </template>

        <template x-if="etat === 'en_surveillance'">
            <div class="mt-4 space-y-3">
                <div class="flex items-center gap-3">
                    {{-- Habille directement le badge pour obtenir les couleurs exactes de la marque. --}}
                    <span class="inline-flex items-center rounded-full bg-brand-success-light px-2 py-0.5 text-xs font-medium text-brand-success-dark">{{ __('Surveillance active') }}</span>
                    <flux:text x-text="nomDossier"></flux:text>
                </div>

                <flux:text class="text-sm text-zinc-500">
                    <span x-text="totalImportes"></span> {{ __('document(s) importé(s)') }},
                    <span x-text="totalRejetes"></span> {{ __('rejeté(s)') }}
                </flux:text>

                {{-- Affiche les scans enregistrés, rangés sur ce poste. --}}
                <flux:text class="text-sm text-zinc-500" x-show="rangement === 'actif'">
                    {{ __('Scans enregistrés rangés dans « Courriers enregistrés / année / mois » de ce dossier.') }}
                    <span x-show="totalRanges > 0">(<span x-text="totalRanges"></span> {{ __('rangé(s) depuis l\'ouverture') }})</span>
                </flux:text>
                <div x-show="rangement === 'a_autoriser'" x-cloak>
                    <flux:button size="xs" variant="outline" icon="folder" x-on:click="autoriserRangement()">{{ __('Autoriser le rangement des scans') }}</flux:button>
                </div>

                <flux:text class="text-sm font-medium" x-show="Object.keys(journal).length">{{ __('Documents détectés dans le dossier') }}</flux:text>

                <ul class="max-h-48 space-y-1 overflow-y-auto text-sm" x-show="Object.keys(journal).length">
                    <template x-for="[nom, info] in Object.entries(journal)" :key="nom">
                        <li class="flex items-center gap-2">
                            <span
                                class="inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium"
                                x-bind:class="{ importe: 'bg-brand-success-light text-brand-success-dark', rejete: 'bg-brand-danger-light text-brand-danger-dark', erreur_temporaire: 'bg-brand-warning-light text-brand-warning-dark' }[info.statut] ?? 'bg-brand-disabled-bg text-brand-disabled-text'"
                                x-text="{ importe: messages.labelImporte, rejete: messages.labelRejete, erreur_temporaire: messages.labelReessai }[info.statut] ?? messages.labelAttente"
                            ></span>
                            <span x-text="nom"></span>
                            <span x-show="info.raison" x-text="info.raison" class="text-zinc-500"></span>
                        </li>
                    </template>
                </ul>
            </div>
        </template>
    </div>

    {{-- ===== Documents importés depuis le dossier surveillé ===== table d'administration persistante. --}}
    <div class="mt-6 flex items-center gap-3">
        <div class="flex size-11 shrink-0 items-center justify-center rounded-full bg-brand-accent-pale text-brand-accent">
            <flux:icon.archive-box class="size-5" />
        </div>
        <div>
            <flux:heading level="2">{{ __('Documents importés depuis le dossier surveillé') }}</flux:heading>
            <flux:subheading>{{ __('Historique persistant de tous les documents reçus via l\'import automatique - visible même après rechargement de la page.') }}</flux:subheading>
        </div>
    </div>

    <div class="mt-4 rounded-2xl border border-brand-border bg-white p-4 shadow-sm dark:border-zinc-700 dark:bg-zinc-900">
        <flux:input wire:model.live.debounce.300ms="rechercheImports" icon="magnifying-glass" :placeholder="__('Rechercher par nom de fichier…')" />
    </div>

    @php $peutToutVoir = auth()->user()->hasPrivilege('brouillons.utiliser_tout'); @endphp

    <div class="mt-4">
        @if ($this->importsDossierSurveille->isEmpty())
            <flux:text class="text-zinc-500">{{ __('Aucun document importé depuis un dossier surveillé pour l\'instant.') }}</flux:text>
        @else
            {{-- Met le tableau au même format que « Tous les courriers ». --}}
            <div class="@container overflow-x-auto rounded-2xl border border-brand-border bg-white shadow-sm dark:border-zinc-700 dark:bg-zinc-900">
                <table class="w-full text-sm">
                    <thead class="border-b border-brand-border bg-brand-surface-soft text-left text-xs font-semibold uppercase tracking-wide text-zinc-500 dark:border-zinc-400 dark:text-zinc-400">
                        <tr>
                            <th class="py-3 pr-3 @min-[60rem]:pr-5 pl-4">{{ __('Nom du fichier') }}</th>
                            @if ($peutToutVoir)
                                <th class="py-3 pr-3 @min-[60rem]:pr-5">{{ __('Importé par') }}</th>
                            @endif
                            <th class="w-px whitespace-nowrap py-3 pr-3 @min-[60rem]:pr-5">{{ __('Date d\'import') }}</th>
                            <th class="w-px whitespace-nowrap py-3 pr-3 @min-[60rem]:pr-5">{{ __('Statut OCR') }}</th>
                            <th class="w-px py-3 pr-4">{{ __('Document') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-zinc-200 dark:divide-zinc-700">
                        @foreach ($this->importsDossierSurveille as $import)
                            <tr wire:key="import-{{ $import->id }}" class="hover:bg-zinc-50 dark:hover:bg-zinc-800">
                                <td class="{{ $peutToutVoir ? 'w-[60%]' : 'w-full' }} min-w-32 py-4 pr-3 @min-[60rem]:pr-5 pl-4 font-medium">
                                    <div class="w-0 min-w-full truncate" title="{{ $import->nom_original }}">{{ $import->nom_original }}</div>
                                </td>
                                @if ($peutToutVoir)
                                    <td class="w-[40%] min-w-20 py-4 pr-3 @min-[60rem]:pr-5 text-zinc-600 dark:text-zinc-400">
                                        <div class="w-0 min-w-full truncate" title="{{ $import->creePar?->name ?? '-' }}">{{ $import->creePar?->name ?? '-' }}</div>
                                    </td>
                                @endif
                                <td class="whitespace-nowrap py-4 pr-3 @min-[60rem]:pr-5 text-zinc-600 dark:text-zinc-400">{{ $import->created_at->format('d/m/Y H:i') }}</td>
                                <td class="whitespace-nowrap py-4 pr-3 @min-[60rem]:pr-5">
                                    {{-- Utilise le même badge que la fiche pour l'OCR. --}}
                                    <span class="{{ match ($import->ocr_statut) {
                                        'reussi' => 'bg-brand-success-light text-brand-success-dark',
                                        'en_cours' => 'bg-brand-info-light text-brand-info-dark',
                                        'echec_qualite', 'echec' => 'bg-brand-danger-light text-brand-danger-dark',
                                        default => 'bg-brand-disabled-bg text-brand-disabled-text',
                                    } }} inline-flex items-center rounded-md px-2 py-0.5 text-xs font-semibold capitalize">
                                        {{ str_replace('_', ' ', $import->ocr_statut) }}
                                    </span>
                                </td>
                                <td class="whitespace-nowrap py-4 pr-4">
                                    @if ($import->finalise_le)
                                        <flux:text class="text-sm text-zinc-500">{{ __('Enregistré le :date', ['date' => $import->finalise_le->format('d/m/Y H:i')]) }}</flux:text>
                                    @elsecan('create', App\Models\Courrier::class)
                                        <flux:button size="xs" variant="outline" :href="route('courriers.nouveau', ['brouillonId' => $import->id])" wire:navigate>
                                            {{ __('Continuer l\'enregistrement') }}
                                        </flux:button>
                                    @else
                                        {{-- Cible l'opérateur de scan sans le privilège de créer. --}}
                                        <flux:text class="text-sm text-zinc-500">{{ __('En attente d\'enregistrement') }}</flux:text>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="mt-4">{{ $this->importsDossierSurveille->links() }}</div>
        @endif
    </div>

    <flux:text class="mt-6 block text-sm text-zinc-500">
        {{ __('Un courrier déjà enregistré ? La numérisation de son document se fait depuis sa fiche.') }}
        @can('create', App\Models\Courrier::class)
            {{ __('Vous préférez saisir à la main sans scanner ?') }}
            <flux:link :href="route('courriers.nouveau')" wire:navigate>{{ __('Enregistrer directement') }}</flux:link>
        @endcan
    </flux:text>
</div>
