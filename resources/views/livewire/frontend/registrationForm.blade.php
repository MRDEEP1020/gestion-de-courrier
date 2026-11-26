<section class="w-full max-w-6xl">
    {{-- Regroupe en un seul composant le formulaire normal et le formulaire confidentiel. --}}
    <flux:breadcrumbs>
        <flux:breadcrumbs.item href="{{ route('dashboard') }}" wire:navigate>{{ __('Accueil') }}</flux:breadcrumbs.item>
        <flux:breadcrumbs.item>{{ __('Courrier') }}</flux:breadcrumbs.item>
        <flux:breadcrumbs.item>{{ $modeConfidentiel ? __('Enregistrer un courrier confidentiel') : __('Enregistrer un courrier') }}</flux:breadcrumbs.item>
    </flux:breadcrumbs>

    <div class="mt-3 flex flex-wrap items-center justify-between gap-3">
        <div class="flex items-center gap-3">
            <div class="flex size-11 shrink-0 items-center justify-center rounded-full {{ $modeConfidentiel ? 'bg-brand-secure' : 'bg-brand-accent' }} text-white">
                @if ($modeConfidentiel)
                    <flux:icon.lock-closed class="size-5" />
                @else
                    <flux:icon.envelope class="size-5" />
                @endif
            </div>
            <div>
                <flux:heading level="1">{{ $modeConfidentiel ? __('Enregistrer un courrier confidentiel') : __('Enregistrer un courrier') }}</flux:heading>
                <flux:subheading>
                    {{ $modeConfidentiel
                        ? __('Le courrier reste fermé - vous ne relevez que le nom visible sur l\'enveloppe, sans jamais l\'ouvrir ni le scanner.')
                        : __('Scannez ou importez le document, puis vérifiez et complétez les informations.') }}
                </flux:subheading>
            </div>
        </div>
        <x-courrier-mode-toggle :actuel="$modeConfidentiel ? 'confidentiel' : 'normal'" />
    </div>

    @if ($modeConfidentiel)
        {{-- Affiche le mode confidentiel sans aucun champ d'envoi de fichier. --}}
        <flux:callout variant="warning" class="mt-6" icon="lock-closed">
            <flux:callout.text>{{ __('N\'ouvrez pas l\'enveloppe. Ce formulaire n\'a volontairement pas de champ pour joindre un document - un courrier confidentiel n\'est jamais scanné.') }}</flux:callout.text>
        </flux:callout>

        @if ($derniereReference)
            <flux:callout variant="success" class="mt-6" icon="check-circle">
                <flux:callout.heading>{{ __('Courrier confidentiel enregistré') }}</flux:callout.heading>
                <flux:callout.text>{{ __('Référence attribuée :') }} <strong>{{ $derniereReference }}</strong></flux:callout.text>
                <x-slot name="actions">
                    <flux:button href="{{ route('courriers.accuse-reception', $derniereCourrierId) }}" target="_blank" size="sm" icon="arrow-down-tray">
                        {{ __('Télécharger l\'accusé de réception') }}
                    </flux:button>
                    <flux:button :href="route('courriers.show', $derniereCourrierId)" wire:navigate size="sm" variant="ghost">
                        {{ __('Voir le courrier') }}
                    </flux:button>
                </x-slot>
            </flux:callout>
        @endif

        <form wire:submit="enregistrer" class="mt-6 max-w-2xl space-y-6">
            <flux:input wire:model="form.destinataire" :label="__('Nom visible sur l\'enveloppe (destinataire)')" label:class="champ-obligatoire" placeholder="{{ __('ex. Monsieur le Directeur Général') }}" required />

            <flux:input type="date" wire:model="form.date_mouvement" :label="__('Date de réception')" label:class="champ-obligatoire" required />

            {{-- Propose seulement les niveaux 2 à 5, un courrier confidentiel n'étant jamais de niveau 1. --}}
            <flux:radio.group wire:model="form.confidentialite" :label="__('Niveau de confidentialité')" label:class="champ-obligatoire">
                @foreach (range(2, \App\Models\User::niveauConfidentialiteMax()) as $niveau)
                    <flux:radio value="{{ $niveau }}" label="{{ __('Niveau :n', ['n' => $niveau]) }}" />
                @endforeach
            </flux:radio.group>

            <div>
                @if ($this->destinatairesTransfert->isEmpty() && $this->servicesTransfert->isEmpty())
                    <flux:text class="mb-2 block font-medium text-brand-text-primary">{{ __('Envoyer directement à') }}</flux:text>
                    <flux:text class="text-zinc-500">{{ __('Aucun destinataire autorisé pour votre compte. Contactez un administrateur.') }}</flux:text>
                @else
                    {{-- Utilise un menu déroulant natif, la variante documentée n'existant pas dans la version installée. --}}
                    <flux:select
                        wire:model="destinataireChoix"
                        :label="__('Envoyer directement à')"
                        :placeholder="__('Choisir un destinataire…')"
                    >
                        @if ($this->destinatairesTransfert->isNotEmpty())
                            <flux:select.group :label="__('Personnes')">
                                @foreach ($this->destinatairesTransfert as $destinataire)
                                    <flux:select.option value="user-{{ $destinataire->id }}">{{ $destinataire->name }}</flux:select.option>
                                @endforeach
                            </flux:select.group>
                        @endif

                        @if ($this->servicesTransfert->isNotEmpty())
                            <flux:select.group :label="__('Services')">
                                @foreach ($this->servicesTransfert as $service)
                                    <flux:select.option value="service-{{ $service->id }}">{{ $service->nom }}</flux:select.option>
                                @endforeach
                            </flux:select.group>
                        @endif
                    </flux:select>
                    @error('destinataireChoix') <flux:text class="mt-2 block text-sm text-brand-danger">{{ $message }}</flux:text> @enderror
                @endif
            </div>

            <div class="flex items-center gap-4">
                @if ($derniereCourrierId)
                    <flux:button :href="route('courriers.show', $derniereCourrierId)" wire:navigate>
                        {{ __('Voir le courrier') }}
                    </flux:button>
                @endif
                <flux:button variant="primary" type="submit" :disabled="$this->destinatairesTransfert->isEmpty() && $this->servicesTransfert->isEmpty()" @class(['ms-auto' => $derniereCourrierId])>
                    {{ __('Enregistrer le courrier confidentiel') }}
                </flux:button>
            </div>
        </form>
    @else
    <div
        x-data="{
            etape: {{ $derniereReference ? 5 : 1 }},
            aller(n) { this.etape = n; },
            async suivant() {
                const formulaire = this.$root.querySelector('form');

                // À l'étape 2, laisse le serveur signaler TOUS les champs fautifs, chacun avec son message, au lieu de la bulle du navigateur sur le premier seulement.
                if (formulaire &amp;&amp; this.etape !== 2) {
                    const champInvalide = Array.from(formulaire.elements).find(
                        (champ) => champ.offsetParent !== null && ! champ.checkValidity()
                    );

                    if (champInvalide) {
                        champInvalide.reportValidity();
                        return;
                    }
                }

                // Vérifie les champs obligatoires côté serveur en sortant de l'étape, les listes n'étant pas validées par le navigateur.
                if (this.etape === 2 &amp;&amp; ! (await this.$wire.validerEtapeInformations())) {
                    return;
                }

                this.etape = Math.min(this.etape + 1, 4);
                this.$wire.$refresh();
            },
            precedent() { this.etape = Math.max(this.etape - 1, 1); },
            versErreur() {
                const blocs = Array.from(this.$root.querySelectorAll('[x-show^=&quot;etape ===&quot;]'));
                const fautif = blocs.find((b) => b.querySelector('[data-flux-error]'));
                if (! fautif) { return; }
                const n = parseInt(fautif.getAttribute('x-show').replace(/\D/g, ''), 10);
                if (n && n < this.etape && this.etape === 4) { this.etape = n; }
            },
        }"
        x-init="window.Livewire.hook('commit', ({ succeed }) => succeed(() => this.$nextTick(() => this.versErreur())))"
        x-on:courrier-enregistre.window="etape = 5"
    >
    {{-- Regroupe sur une page les cinq étapes : scan, informations, OCR pré-rempli, pièce jointe et confirmation. --}}

    {{-- Affiche l'indicateur d'étapes, cliquable pour revenir en arrière mais jamais pour avancer. --}}
    <div class="mt-6 overflow-x-auto rounded-2xl border border-brand-border bg-white p-4 shadow-sm dark:border-zinc-700 dark:bg-zinc-900">
        <div class="flex min-w-max items-center">
            @foreach ([
                1 => ['Document', 'Scan / Import'],
                2 => ['Informations', 'Vérification & correction'],
                3 => ['Pièces jointes', 'Ajout de fichiers'],
                4 => ['Validation', 'Enregistrement'],
                5 => ['Confirmation', 'Référence générée'],
            ] as $n => [$titre, $sous])
                <button
                    type="button"
                    x-on:click="if ({{ $n }} <= etape) aller({{ $n }})"
                    class="flex items-center gap-2 text-left"
                    x-bind:class="{{ $n }} > etape ? 'cursor-default' : 'cursor-pointer'"
                >
                    <span
                        class="flex size-7 shrink-0 items-center justify-center rounded-full text-xs font-semibold"
                        x-bind:class="etape === {{ $n }} ? 'bg-brand-accent text-white' : (etape > {{ $n }} ? 'bg-brand-success text-white' : 'bg-brand-disabled-bg text-brand-disabled-text')"
                    >
                        <template x-if="etape > {{ $n }}"><flux:icon.check class="size-4" /></template>
                        <template x-if="etape <= {{ $n }}"><span>{{ $n }}</span></template>
                    </span>
                    <span class="hidden sm:block">
                        <span class="block text-sm font-medium" x-bind:class="etape === {{ $n }} ? 'text-brand-text-primary' : 'text-brand-text-secondary'">{{ __($titre) }}</span>
                        <span class="block text-xs text-brand-text-muted">{{ __($sous) }}</span>
                    </span>
                </button>
                @if ($n < 5)
                    <div class="mx-3 h-px w-8 shrink-0 bg-brand-border sm:w-12"></div>
                @endif
            @endforeach
        </div>
    </div>

    @assets
        @vite('resources/js/scan-watcher.js')
        @vite('resources/js/document-preview.js')
    @endassets

    {{-- Garde l'ouverture du panneau d'aperçu dans Alpine, sans effet sur les données. --}}
    <form wire:submit="enregistrer" novalidate x-data="{ apercuOuvert: true }" class="mt-6 grid gap-6" :class="apercuOuvert ? 'lg:grid-cols-[1fr_320px]' : 'lg:grid-cols-1'">
        <div class="relative space-y-6">
            {{-- Affiche le même écran de chargement pour trois moments, l'aperçu restant visible. --}}
            {{-- Annonce l'ouverture d'un document en attente. --}}
            <x-chargement x-data="{ visible: false }" x-show="visible" x-cloak x-on:chargement-document.window="visible = true"
                :titre="__('Ouverture du document…')" :astuce="__('Astuce : Ctrl + K pour rechercher un courrier à tout moment.')" />

            {{-- Annonce l'import d'un fichier ou le changement de document principal. --}}
            <x-chargement wire:loading.flex wire:target="importerFichier,utiliserCommePrincipal"
                :titre="__('Préparation du document…')" :astuce="__('Astuce : Ctrl + K pour rechercher un courrier à tout moment.')" />

            {{-- Annonce l'extraction du texte puis le pré-remplissage, sans jamais bloquer si le temps réel n'arrive pas. --}}
            @if ($this->brouillon && in_array($this->brouillon->ocr_statut, ['non_traite', 'en_cours'], true))
                <x-chargement wire:key="chargement-ocr-{{ $this->brouillon->id }}" x-data="{ masque: false }" x-show="!masque"
                    :titre="__('Extraction du texte et pré-remplissage…')"
                    :texte="__('Les champs se rempliront tout seuls dès la fin de l\'analyse : il vous restera à les vérifier.')"
                    :astuce="__('Astuce : Ctrl + K pour rechercher un courrier à tout moment.')">
                    <flux:button type="button" size="sm" variant="ghost" class="mt-2" x-on:click="masque = true">{{ __('Continuer sans attendre') }}</flux:button>
                </x-chargement>
            @endif

            {{-- Affiche le bouton de réouverture du panneau, de type bouton pour ne pas envoyer le formulaire. --}}
            @if ($this->brouillon?->fichier_path)
                <div class="flex justify-end" x-show="!apercuOuvert" x-cloak>
                    <flux:button type="button" size="sm" variant="ghost" icon="eye" x-on:click="apercuOuvert = true">
                        {{ __('Aperçu du document') }}
                    </flux:button>
                </div>
            @endif

            {{-- ===== Étape 1 : document ===== --}}
            <div x-show="etape === 1" x-cloak class="space-y-4 rounded-2xl border border-brand-border bg-white p-5 shadow-sm dark:border-zinc-700 dark:bg-zinc-900">
                <div class="flex items-center gap-2">
                    <flux:icon.document-text class="size-4 text-brand-text-secondary" />
                    <flux:heading level="3">{{ __('Scan / Import du document') }}</flux:heading>
                </div>

                @if ($this->brouillon)
                    <div class="flex items-start gap-3 rounded-xl bg-brand-success-light p-3">
                        <flux:icon.check-circle class="size-5 shrink-0 text-brand-success-dark" />
                        <div class="text-sm text-brand-success-dark">
                            <div class="font-medium">{{ $this->brouillon->nom_original }}</div>
                            @if ($this->brouillon->numero_tampon_detecte)
                                <div>{{ __('Numéro détecté sur le tampon (indicatif)') }} : {{ $this->brouillon->numero_tampon_detecte }}</div>
                            @elseif ($this->brouillon->ocr_statut === 'en_cours')
                                <div>{{ __('extraction en cours…') }}</div>
                            @endif
                        </div>
                        <flux:button type="button" size="sm" variant="ghost" icon="trash" wire:click="annulerDocument" class="ms-auto shrink-0">{{ __('Annuler') }}</flux:button>
                    </div>

                    @if ($champsProposesAutomatiquement)
                        <flux:text class="text-brand-warning">
                            {{ __('Certains champs (objet, destinataire, service, type de document, date, mode de réception, nom/organisation/téléphone/email/adresse de l\'expéditeur) ont été proposés automatiquement d\'après le texte détecté - vérifiez avant de confirmer.') }}
                        </flux:text>
                    @endif
                @endif

                {{-- Joint au courrier les autres documents scannés, chacun pouvant devenir le principal. --}}
                @if ($this->brouillonsSupplementaires->isNotEmpty())
                    <div>
                        <flux:text class="text-sm font-medium">{{ __('Autres documents de ce courrier') }}</flux:text>
                        <ul class="mt-2 divide-y divide-brand-border rounded-lg border border-brand-border dark:divide-zinc-700 dark:border-zinc-700">
                            @foreach ($this->brouillonsSupplementaires as $supplementaire)
                                <li wire:key="document-supplementaire-{{ $supplementaire->id }}" class="flex items-center justify-between gap-3 px-3 py-2 text-sm">
                                    <span class="flex min-w-0 items-center gap-2">
                                        <flux:icon.paper-clip class="size-4 shrink-0 text-brand-text-secondary" />
                                        <span class="truncate">{{ $supplementaire->nom_original }}</span>
                                    </span>
                                    <span class="flex shrink-0 items-center gap-1">
                                        <flux:button size="xs" variant="ghost" wire:click="utiliserCommePrincipal({{ $supplementaire->id }})">{{ __('Document principal') }}</flux:button>
                                        <flux:button size="xs" variant="ghost" icon="x-mark" wire:click="retirerBrouillon({{ $supplementaire->id }})" :aria-label="__('Retirer :nom', ['nom' => $supplementaire->nom_original])" />
                                    </span>
                                </li>
                            @endforeach
                        </ul>
                        <flux:text class="mt-1 text-xs text-zinc-500">{{ __('Seul le document principal sert au pré-remplissage ; les autres sont joints au courrier.') }}</flux:text>
                    </div>
                @endif

                {{-- Masque l'import manuel pendant que la surveillance du dossier tourne. --}}
                <div
                    class="space-y-2"
                    x-data="{ surveillanceActive: false }"
                    x-on:scan-watcher-etat.window="surveillanceActive = ['chargement', 'en_surveillance'].includes($event.detail.etat)"
                    x-show="!surveillanceActive"
                >
                    <flux:text class="text-sm font-medium">{{ $this->brouillon ? __('Ajouter d\'autres documents à ce courrier') : __('Importer un ou plusieurs fichiers') }}</flux:text>

                    <div class="flex flex-wrap items-center gap-3">
                        {{-- Cible une page réservée au privilège de numérisation.
                        @if (! $this->brouillon)
                            @can('numeriser', App\Models\Courrier::class)
                                <flux:button type="button" variant="primary" icon="camera" :href="route('courriers.numeriser-nouveau')" wire:navigate>{{ __('Scanner') }}</flux:button>
                            @endcan
                        @endif --}}

                        <input type="file" wire:model="documentsImportes" multiple accept=".pdf,.jpg,.jpeg,.png,.tif,.tiff" aria-label="{{ __('Importer un ou plusieurs fichiers') }}"
                            class="block w-full min-w-0 max-w-sm text-sm text-zinc-600 file:mr-4 file:rounded-lg file:border-0 file:bg-zinc-100 file:px-4 file:py-2 file:text-sm file:font-medium hover:file:bg-zinc-200 dark:text-zinc-300 dark:file:bg-zinc-700 dark:hover:file:bg-zinc-600" />

                        {{-- <flux:button type="button" variant="outline" wire:click="importerFichier" wire:loading.attr="disabled" wire:target="documentsImportes,importerFichier">
                            {{ __('Importer') }}
                        </flux:button> --}}
                    </div>

                    <flux:text class="text-sm text-zinc-500">
                        {{ __('Formats acceptés : PDF, JPG, PNG | Taille max : 10 Mo') }}
                        {{-- @unless ($this->brouillon)
                            - {{ __('plusieurs fichiers possibles (ex. la lettre et la facture) : le premier sert au pré-remplissage, les autres sont joints au courrier.') }}
                        @endunless --}}
                    </flux:text>
                    <div wire:loading wire:target="importerFichier" class="text-sm text-zinc-500">{{ __('Import en cours…') }}</div>
                    <flux:error name="documentsImportes" />
                </div>

                @if ($this->brouillonsEnAttente->isNotEmpty())
                    @php $estAdministrateur = auth()->user()->hasPrivilege('brouillons.utiliser_tout'); @endphp
                    <flux:field>
                        {{-- Choisit le document à enregistrer, ou le joint au courrier s'il y en a déjà un principal. --}}
                        @if ($this->brouillon)
                            <flux:select x-on:change="if ($event.target.value) { $wire.joindreBrouillon(Number($event.target.value)); $event.target.value = ''; }">
                                <flux:select.option value="">{{ __('Joindre aussi un document scanné en attente') }}</flux:select.option>
                                @foreach ($this->brouillonsEnAttente as $autre)
                                    <flux:select.option value="{{ $autre->id }}">
                                        {{ $autre->nom_original }}{{ $estAdministrateur ? ' - '.$autre->creePar->name : '' }} - {{ $autre->created_at->diffForHumans() }}
                                    </flux:select.option>
                                @endforeach
                            </flux:select>
                        @else
                            <flux:select x-on:change="if ($event.target.value) { window.dispatchEvent(new CustomEvent('chargement-document')); Livewire.navigate($event.target.value); }">
                                <flux:select.option value="">{{ __('Choisir un autre document scanné en attente') }}</flux:select.option>
                                @foreach ($this->brouillonsEnAttente as $autre)
                                    <flux:select.option value="{{ route('courriers.nouveau', ['brouillonId' => $autre->id]) }}">
                                        {{ $autre->nom_original }} ({{ str_replace('_', ' ', $autre->ocr_statut) }}){{ $estAdministrateur ? ' - '.$autre->creePar->name : '' }} - {{ $autre->created_at->diffForHumans() }}
                                    </flux:select.option>
                                @endforeach
                            </flux:select>
                        @endif
                        <div class="mt-2">{{ $this->brouillonsEnAttente->links() }}</div>
                    </flux:field>
                @endif

                @error('brouillonId') <flux:text class="text-sm text-brand-danger">{{ $message }}</flux:text> @enderror

                {{-- Affiche une simple ligne quand la surveillance du dossier tourne déjà. --}}
                <div
                    x-data="surveillanceDossier()"
                    x-effect="window.dispatchEvent(new CustomEvent('scan-watcher-etat', { detail: { etat } }))"
                    data-mode="execution"
                    data-msg-droits-perdus="{{ __('Import automatique interrompu - contactez l\'administrateur.') }}"
                    data-msg-acces-refuse="{{ __('Accès au dossier refusé.') }}"
                    data-msg-erreur-temporaire="{{ __('Échec temporaire - nouvel essai au prochain cycle.') }}"
                >
                    <input type="file" wire:model="document" id="scan-watcher-entree-cachee" class="hidden" tabindex="-1" aria-hidden="true">

                    <template x-if="etat === 'en_surveillance'">
                        <span class="inline-flex items-center rounded-full bg-brand-success-light px-2 py-0.5 text-xs font-medium text-brand-success-dark">{{ __('Import automatique actif') }}</span>
                    </template>

                    {{-- Redonne l'accès au dossier en un clic, sans reconfigurer. --}}
                    <template x-if="etat === 'a_reprendre'">
                        <flux:button size="xs" variant="outline" icon="folder-open" x-on:click="reprendre()">{{ __('Autoriser l\'import automatique') }}</flux:button>
                    </template>

                    <template x-if="etat === 'en_pause_erreur'">
                        <flux:text class="text-xs text-brand-warning" x-text="messageErreur"></flux:text>
                    </template>

                    {{-- Demande l'autorisation d'écriture du navigateur pour ranger les scans. --}}
                    <template x-if="rangement === 'a_autoriser'">
                        <flux:button size="xs" variant="outline" icon="folder" x-on:click="autoriserRangement()">{{ __('Autoriser le rangement des scans') }}</flux:button>
                    </template>
                </div>

                <div class="flex justify-end">
                    <flux:button type="button" variant="primary" x-on:click="suivant()">{{ __('Suivant') }} →</flux:button>
                </div>
            </div>

            {{-- ===== Étape 2 : informations générales et OCR ===== --}}
            <div x-show="etape === 2" x-cloak class="space-y-6 rounded-2xl border border-brand-border bg-white p-5 shadow-sm dark:border-zinc-700 dark:bg-zinc-900">
                <div class="flex items-center gap-2">
                    <flux:icon.identification class="size-4 text-brand-text-secondary" />
                    <flux:heading level="3">{{ __('Informations générales') }}</flux:heading>
                </div>

                {{-- Regroupe les champs en carte d'étape, sans changer leurs contrôles. --}}
                <div class="grid gap-6 sm:grid-cols-3">
                    <flux:select wire:model.live="form.sens" :label="__('Sens du courrier')" label:class="champ-obligatoire" class="invalid:border-brand-danger valid:border-brand-success" required>
                        <flux:select.option value="entrant">{{ __('Entrant') }}</flux:select.option>
                        <flux:select.option value="sortant">{{ __('Sortant') }}</flux:select.option>
                    </flux:select>

                    <flux:select wire:model="form.priorite" :label="__('Priorité')" label:class="champ-obligatoire" class="invalid:border-brand-danger valid:border-brand-success" required>
                        <flux:select.option value="basse">{{ __('Basse') }}</flux:select.option>
                        <flux:select.option value="normale">{{ __('Normale') }}</flux:select.option>
                        <flux:select.option value="haute">{{ __('Haute') }}</flux:select.option>
                        <flux:select.option value="urgente">{{ __('Urgente') }}</flux:select.option>
                    </flux:select>

                    <flux:select wire:model.live="form.confidentialite" :label="__('Confidentialité')" label:class="champ-obligatoire" class="invalid:border-brand-danger valid:border-brand-success" required>
                        @foreach (range(1, \App\Models\User::niveauConfidentialiteMax()) as $niveau)
                            <flux:select.option value="{{ $niveau }}">{{ __('Niveau :n', ['n' => $niveau]) }}</flux:select.option>
                        @endforeach
                    </flux:select>
                </div>

                <div class="grid gap-6 sm:grid-cols-2">
                    <flux:field>
                        <flux:input type="date" wire:model="form.date_mouvement" :label="__('Date de réception')" label:class="champ-obligatoire" class:input="invalid:border-brand-danger valid:border-brand-success" required />
                    </flux:field>

                    {{-- Laisse choisir le service seulement pour un courrier sortant, un entrant étant transféré après. --}}
                    @if ($form->sens === 'sortant')
                        <div class="grid gap-3 sm:col-span-2 sm:grid-cols-4">
                            {{-- Choisit le service par une cascade site, direction, département, service. --}}
                            {{-- Rend le site facultatif, des départements existant sans site. --}}
                            <flux:field>
                                <flux:select wire:model.live="siteSelectionneId" :label="__('Site')" placeholder="{{ __('Aucun (racine)') }}" class="invalid:border-brand-danger valid:border-brand-success">
                                    <flux:select.option value="">{{ __('Aucun (racine)') }}</flux:select.option>
                                    @foreach ($this->sitesDisponibles as $site)
                                        <flux:select.option value="{{ $site->id }}">{{ $site->name }}</flux:select.option>
                                    @endforeach
                                </flux:select>
                            </flux:field>
                            {{-- Rend la direction facultative, un département pouvant dépendre directement du site. --}}
                            @if ($this->directionsDisponibles->isNotEmpty())
                                <flux:field>
                                    <flux:select wire:model.live="directionSelectionneeId" :label="__('Direction')" placeholder="{{ __('Aucune (direct)') }}">
                                        <flux:select.option value="">{{ __('Aucune (direct)') }}</flux:select.option>
                                        @foreach ($this->directionsDisponibles as $direction)
                                            <flux:select.option value="{{ $direction->id }}">{{ $direction->name }}</flux:select.option>
                                        @endforeach
                                    </flux:select>
                                </flux:field>
                            @endif
                            @if ($this->departementsDisponibles->isNotEmpty())
                                <flux:field>
                                    {{-- Exige le département seulement pour un courrier sortant. --}}
                                    {{-- Inclut les services rattachés directement à la direction ou au site. --}}
                                    <flux:select wire:model.live="departementSelectionneId" :label="__('Département / Service')" label:class="champ-obligatoire" placeholder="{{ __('Choisir un département ou un service') }}" :required="$form->sens === 'sortant'">
                                        @foreach ($this->departementsDisponibles as $departement)
                                            <flux:select.option value="{{ $departement->id }}">{{ $departement->name }}</flux:select.option>
                                        @endforeach
                                    </flux:select>
                                </flux:field>
                            @endif
                            @if ($departementSelectionneId && $this->unitesDisponibles->isNotEmpty())
                                <flux:field>
                                    <flux:select wire:model.live="uniteSelectionneeId" :label="__('Service / Unité')" placeholder="{{ __('Aucun (le niveau au-dessus reçoit directement)') }}">
                                        <flux:select.option value="">{{ __('Aucun (le niveau au-dessus reçoit directement)') }}</flux:select.option>
                                        @foreach ($this->unitesDisponibles as $unite)
                                            <flux:select.option value="{{ $unite->id }}">{{ $unite->name }}</flux:select.option>
                                        @endforeach
                                    </flux:select>
                                </flux:field>
                            @endif
                            @if ($champsProposesAutomatiquement && $form->service_id)
                                {{-- <flux:description class="text-brand-warning sm:col-span-3">{{ __('Proposé automatiquement - à vérifier') }}</flux:description> --}}
                            @endif
                            @error('form.service_id') <flux:text class="text-sm text-brand-danger sm:col-span-3">{{ $message }}</flux:text> @enderror
                        </div>
                    @else
                        {{-- <flux:text class="self-end pb-2 text-sm text-zinc-500">
                            {{ __('Le service sera choisi au moment du transfert, après l\'enregistrement (un sinistre lui est transféré automatiquement).') }}
                        </flux:text> --}}
                    @endif
                </div>

                <flux:field>
                    <flux:input wire:model="form.objet" :label="__('Objet du courrier')" label:class="champ-obligatoire" class:input="invalid:border-brand-danger valid:border-brand-success" required />
                    @if ($champsProposesAutomatiquement && $form->objet)
                        {{-- <flux:description class="text-brand-warning">{{ __('Proposé automatiquement - à vérifier') }}</flux:description> --}}
                    @elseif ($form->confidentialite > 1)
                        <flux:description>{{ __('Courrier confidentiel : l\'objet réel n\'a pas à être consulté par l\'agent qui enregistre - ce texte générique est normal.') }}</flux:description>
                    @endif
                </flux:field>

                <div class="grid gap-6 sm:grid-cols-2">
                    <flux:field>
                        @if ($typeDocumentPersonnalise)
                            <flux:input wire:model="form.type_document" :label="__('Type de document')" label:class="champ-obligatoire" placeholder="{{ __('Précisez le type de document…') }}" class:input="invalid:border-brand-danger valid:border-brand-success" required />
                            <flux:link href="#" wire:click.prevent="choisirTypeDocumentDansLaListe" class="text-sm">{{ __('Choisir dans la liste plutôt') }}</flux:link>
                        @else
                            <flux:select wire:model.live="form.type_document" :label="__('Type de document')" label:class="champ-obligatoire" placeholder="{{ __('Choisir') }}" class="invalid:border-brand-danger valid:border-brand-success" required>
                                @foreach (\App\Livewire\Backend\Forms\CourrierForm::typesDocument() as $type)
                                    <flux:select.option value="{{ $type }}">{{ $type }}</flux:select.option>
                                @endforeach
                                <flux:select.option value="__autre__">{{ __('Autre (préciser)') }}</flux:select.option>
                            </flux:select>
                        @endif
                        {{-- @if ($champsProposesAutomatiquement && $form->type_document)
                            <flux:description class="text-brand-warning">{{ __('Proposé automatiquement - à vérifier') }}</flux:description>
                        @endif --}}
                    </flux:field>
                    {{-- @error('from.type_document')
                        <flux:text class="text-sm text-brand-danger">{{ $message }}</flux:text>
                    @enderror --}}

                    <flux:select wire:model="form.sous_type_sinistre" :label="__('Sous-type (si sinistre)')" placeholder="{{ __('Sans objet') }}">
                        <flux:select.option value="">{{ __('Sans objet') }}</flux:select.option>
                        <flux:select.option value="materiel">{{ __('Matériel') }}</flux:select.option>
                        <flux:select.option value="corporel">{{ __('Corporel') }}</flux:select.option>
                    </flux:select>

                    @if ($form->estUnSinistre())
                        <flux:input wire:model="referenceExterne" :label="__('Référence externe')" placeholder="{{ __('ex. V/Réf ou V/DOS indiqué par le cabinet/garage/expert') }}" />
                    @endif

                    <flux:field>
                        <flux:select wire:model="form.mode_reception" :label="__('Mode de réception')" label:class="champ-obligatoire" class="invalid:border-brand-danger valid:border-brand-success" required>
                            <flux:select.option value="depot_physique">{{ __('Dépôt physique') }}</flux:select.option>
                            <flux:select.option value="email">{{ __('Email') }}</flux:select.option>
                            <flux:select.option value="poste">{{ __('Poste') }}</flux:select.option>
                            <flux:select.option value="fax">{{ __('Fax') }}</flux:select.option>
                        </flux:select>
                        @if ($modeReceptionProposeAutomatiquement)
                            {{-- <flux:description class="text-brand-warning">{{ __('Proposé automatiquement - à vérifier') }}</flux:description> --}}
                        @endif
                    </flux:field>
                </div>

                <flux:separator text="{{ __('Expéditeur') }}" />

                {{-- @if ($champsProposesAutomatiquement)
                    <flux:text class="text-brand-warning">{{ __('Champs ci-dessous proposés automatiquement depuis le texte détecté - vérifiez avant de confirmer.') }}</flux:text>
                @endif --}}

                <div class="grid gap-6 sm:grid-cols-2">
                    <flux:field>
                        <flux:input wire:model="form.expediteur_nom" :label="__('Nom')" label:class="champ-obligatoire" class="invalid:border-brand-danger valid:border-brand-success" required/>
                        @if ($champsProposesAutomatiquement && $form->expediteur_nom)
                            {{-- <flux:description class="text-brand-warning">{{ __('Proposé automatiquement - à vérifier') }}</flux:description> --}}
                        @endif
                    </flux:field>
                    <flux:field>
                        <flux:input wire:model="form.expediteur_organisation" :label="__('Organisation')" label:class="champ-obligatoire" class="invalid:border-brand-danger valid:border-brand-success" required/>
                        @if ($champsProposesAutomatiquement && $form->expediteur_organisation)
                            {{-- <flux:description class="text-brand-warning">{{ __('Proposé automatiquement - à vérifier') }}</flux:description> --}}
                        @endif
                    </flux:field>
                </div>
                <div class="grid gap-6 sm:grid-cols-2">
                    <flux:field>
                        <flux:input wire:model="form.expediteur_telephone" :label="__('Téléphone')" label:class="champ-obligatoire" class="invalid:border-brand-danger valid:border-brand-success" required/>
                        @if ($champsProposesAutomatiquement && $form->expediteur_telephone)
                            {{-- <flux:description class="text-brand-warning">{{ __('Proposé automatiquement - à vérifier') }}</flux:description> --}}
                        @endif
                    </flux:field>
                    <flux:field>
                        <flux:input type="email" wire:model="form.expediteur_email" :label="__('Email')" label:class="champ-obligatoire" class="invalid:border-brand-danger valid:border-brand-success" required/>
                        @if ($champsProposesAutomatiquement && $form->expediteur_email)
                            {{-- <flux:description class="text-brand-warning">{{ __('Proposé automatiquement - à vérifier') }}</flux:description> --}}
                        @endif
                    </flux:field>
                </div>
                <flux:field>
                    <flux:input wire:model="form.expediteur_adresse" :label="__('Adresse')" />
                    @if ($champsProposesAutomatiquement && $form->expediteur_adresse)
                        {{-- <flux:description class="text-brand-warning">{{ __('Proposé automatiquement - à vérifier') }}</flux:description> --}}
                    @endif
                </flux:field>

                <div class="grid gap-6 sm:grid-cols-2">
                    <flux:field>
                        <flux:input wire:model="form.expediteur_rc" :label="__('RC (Registre du Commerce)')" label:class="champ-obligatoire" class="invalid:border-brand-danger valid:border-brand-success" required/>
                        @if ($champsProposesAutomatiquement && $form->expediteur_rc)
                            {{-- <flux:description class="text-brand-warning">{{ __('Proposé automatiquement - à vérifier') }}</flux:description> --}}
                        @endif
                    </flux:field>
                    <flux:field>
                        <flux:input wire:model="form.expediteur_niu" :label="__('NIU (Numéro d\'Identifiant Unique)')" label:class="champ-obligatoire" class="invalid:border-brand-danger valid:border-brand-success" required/>
                        @if ($champsProposesAutomatiquement && $form->expediteur_niu)
                            {{-- <flux:description class="text-brand-warning">{{ __('Proposé automatiquement - à vérifier') }}</flux:description> --}}
                        @endif
                    </flux:field>
                </div>

                <flux:field>
                    <flux:textarea wire:model="form.destinataire" :label="__('Destinataire(s)')" rows="2" label:class="champ-obligatoire" />
                    @if ($champsProposesAutomatiquement && $form->destinataire)
                        {{-- <flux:description class="text-brand-warning">{{ __('Proposé automatiquement - à vérifier') }}</flux:description> --}}
                    @endif
                </flux:field>

                <div class="flex justify-between">
                    <flux:button type="button" variant="outline" x-on:click="precedent()">← {{ __('Précédent') }}</flux:button>
                    <flux:button type="button" variant="primary" x-on:click="suivant()">{{ __('Suivant') }} →</flux:button>
                </div>
            </div>

            {{-- ===== Étape 3 : pièces jointes ===== --}}
            <div x-show="etape === 3" x-cloak class="space-y-4 rounded-2xl border border-brand-border bg-white p-5 shadow-sm dark:border-zinc-700 dark:bg-zinc-900">
                <div class="flex items-center gap-2">
                    <flux:icon.paper-clip class="size-4 text-brand-text-secondary" />
                    <flux:heading level="3">{{ __('Informations complémentaires') }}</flux:heading>
                </div>

                <flux:field>
                    <flux:label>
                        {{ $this->brouillon ? __('Fichiers supplémentaires (optionnel)') : __('Fichiers (optionnel - copies déjà numériques, ex. pièces jointes d\'un email)') }}
                    </flux:label>
                    <flux:description>
                        @if ($this->brouillon)
                            {{ __('Le document scanné ci-dessus sera automatiquement rattaché comme document principal - inutile de le re-téléverser ici. Ajoutez ici les autres documents reçus EN PLUS (ex. une facture jointe à la lettre, une pièce d\'identité).') }}
                        @else
                            {{ __('Vous pouvez joindre plusieurs fichiers (ex. une facture et une lettre du même expéditeur), en une ou plusieurs fois. PDF, JPG ou PNG, 10 Mo chacun, 10 fichiers maximum.') }}
                            {{ __('Un courrier physique sans copie numérique sera numérisé au Module 2.') }}
                        @endif
                    </flux:description>
                    @include('partials.pieces-jointes-ajout')
                </flux:field>

                <flux:field>
                    <flux:textarea wire:model.live.debounce.300ms="commentaire" :label="__('Commentaires (optionnel)')" rows="3" placeholder="{{ __('Ajouter un commentaire…') }}" maxlength="500" />
                    <flux:error name="commentaire" />
                    <flux:description class="text-end">{{ strlen($commentaire) }}/500</flux:description>
                </flux:field>

                <div class="flex justify-between">
                    <flux:button type="button" variant="outline" x-on:click="precedent()">← {{ __('Précédent') }}</flux:button>
                    <flux:button type="button" variant="primary" x-on:click="suivant()">{{ __('Suivant') }} →</flux:button>
                </div>
            </div>

            {{-- ===== Étape 4 : validation ===== --}}
            <div x-show="etape === 4" x-cloak class="space-y-4 rounded-2xl border border-brand-border bg-white p-5 shadow-sm dark:border-zinc-700 dark:bg-zinc-900">
                <div class="flex items-center gap-2">
                    <flux:icon.check-badge class="size-4 text-brand-text-secondary" />
                    <flux:heading level="3">{{ __('Validation') }}</flux:heading>
                </div>

                <flux:text class="text-sm text-zinc-500">{{ __('Vérifiez le récapitulatif avant l\'enregistrement définitif - le numéro de référence sera généré à la confirmation.') }}</flux:text>

                <dl class="grid gap-3 rounded-xl border border-brand-border p-4 text-sm sm:grid-cols-2 dark:border-zinc-700">
                    <div><dt class="text-brand-text-secondary">{{ __('Sens') }}</dt><dd class="font-medium">{{ $form->sens === 'entrant' ? __('Entrant') : __('Sortant') }}</dd></div>
                    <div><dt class="text-brand-text-secondary">{{ __('Type de document') }}</dt><dd class="font-medium">{{ $form->type_document ?: '-' }}</dd></div>
                    <div><dt class="text-brand-text-secondary">{{ __('Date de réception') }}</dt><dd class="font-medium">{{ $form->date_mouvement ?: '-' }}</dd></div>
                    <div><dt class="text-brand-text-secondary">{{ __('Priorité') }}</dt><dd class="font-medium capitalize">{{ $form->priorite }}</dd></div>
                    <div><dt class="text-brand-text-secondary">{{ __('Confidentialité') }}</dt><dd class="font-medium">{{ __('Niveau :n', ['n' => $form->confidentialite]) }}</dd></div>
                    <div><dt class="text-brand-text-secondary">{{ __('Objet') }}</dt><dd class="font-medium">{{ $form->objet ?: '-' }}</dd></div>
                    <div class="sm:col-span-2"><dt class="text-brand-text-secondary">{{ __('Expéditeur') }}</dt><dd class="font-medium">{{ $form->expediteur_nom ?: $form->expediteur_organisation ?: '-' }}</dd></div>
                    <div class="sm:col-span-2"><dt class="text-brand-text-secondary">{{ __('Destinataire(s)') }}</dt><dd class="font-medium">{{ $form->destinataire ?: '-' }}</dd></div>
                </dl>

                <div class="flex items-center justify-between">
                    <flux:button type="button" variant="outline" x-on:click="precedent()">← {{ __('Précédent') }}</flux:button>
                    <div class="flex items-center gap-4">
                        @if ($derniereCourrierId)
                            <flux:button :href="route('courriers.show', $derniereCourrierId)" wire:navigate>{{ __('Voir le courrier') }}</flux:button>
                        @endif
                        <flux:button variant="primary" type="submit">{{ __('Enregistrer le courrier') }}</flux:button>
                    </div>
                </div>
            </div>

            {{-- ===== Étape 5 : confirmation ===== --}}
            <div x-show="etape === 5" x-cloak class="space-y-4 rounded-2xl border border-brand-border bg-white p-5 shadow-sm dark:border-zinc-700 dark:bg-zinc-900">
                @if ($derniereReference)
                    <div class="flex flex-col items-center gap-3 py-6 text-center">
                        <div class="flex size-14 items-center justify-center rounded-full bg-brand-success-light">
                            <flux:icon.check-circle class="size-7 text-brand-success-dark" />
                        </div>
                        <flux:heading level="2">{{ __('Courrier enregistré') }}</flux:heading>
                        <flux:text>{{ __('Référence attribuée :') }} <strong>{{ $derniereReference }}</strong></flux:text>
                        <div class="mt-2 flex gap-3">
                            @if ($derniereCourrierId)
                                <flux:button :href="route('courriers.show', $derniereCourrierId)" wire:navigate>{{ __('Voir le courrier') }}</flux:button>
                            @endif
                            <flux:button variant="primary" x-on:click="aller(1)" wire:click="nouveauCourrier">{{ __('Enregistrer un autre courrier') }}</flux:button>
                        </div>
                    </div>
                @endif
            </div>

            {{-- Ajoute un bouton vers « Mes courriers » en bas du formulaire. --}}
            <div class="flex flex-wrap items-center gap-2">
                <flux:button type="button" variant="ghost" :href="route('dashboard')" wire:navigate>
                    {{ __('Enregistrer et continuer plus tard') }}
                </flux:button>
                @can('voirMesCourriers', App\Models\Courrier::class)
                    <flux:button variant="outline" icon="inbox-stack" :href="route('courriers.mes-courriers')" wire:navigate>
                        {{ __('Mes courriers') }}
                    </flux:button>
                @endcan
            </div>
        </div>

        {{-- Affiche l'aperçu du document, le rappel des règles et la procédure confidentielle dans la colonne latérale. --}}
        <div class="sticky top-20 self-start space-y-6" x-show="apercuOuvert">
            <div class="rounded-2xl border border-brand-border bg-white p-4 shadow-sm dark:border-zinc-700 dark:bg-zinc-900">
                <div class="mb-3 flex items-center gap-2">
                    <flux:icon.information-circle class="size-4 text-brand-accent" />
                    <flux:heading level="3">{{ __('Aperçu du document') }}</flux:heading>
                    {{-- Masque le panneau latéral avec un bouton de type bouton pour ne pas envoyer le formulaire. --}}
                    @if ($this->brouillon?->fichier_path)
                        <flux:button type="button" size="sm" variant="ghost" icon="x-mark" class="ms-auto shrink-0" x-on:click="apercuOuvert = false">
                            {{ __('Fermer') }}
                        </flux:button>
                    @endif
                </div>

                @if ($this->brouillon?->fichier_path)
                    {{-- Affiche l'aperçu sécurisé d'un PDF ou d'une photo en pages filigranées. --}}
                        {{-- Intègre la barre d'outils au panneau toujours visible, plutôt qu'à une fenêtre à part. --}}
                        {{-- Garde l'instance de la visionneuse hors de l'état Alpine, dont le proxy casse ses champs privés. --}}
                        {{-- Évite à Livewire de recréer la visionneuse à chaque mise à jour du formulaire. --}}
                        <div
                            wire:key="apercu-document-{{ $this->brouillon->id }}"
                            wire:ignore
                            x-data="{
                                erreur: null,
                                zoom: 100,
                                url: @js(route('apercus.manifeste', ['brouillon', $this->brouillon->id])),
                                pageActuelle: 1,
                                numPages: 1,
                                // Reprend la visionneuse du registre à chaque action et la resynchronise sur les éléments actuels.
                                instance() {
                                    const apercu = window.DocumentPreview.obtenir(this.url + ':panneau');
                                    apercu.boite = document.getElementById('apercu-document-corps');
                                    apercu.conteneur = document.getElementById('apercu-document-conteneur');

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
                                        console.error('[aperçu document]', e);
                                        this.erreur = e.message ?? String(e);
                                    }
                                },
                                async zoomer(nouveauZoom) {
                                    this.zoom = nouveauZoom;

                                    try {
                                        await this.instance().zoomer(this.zoom);
                                    } catch (e) {
                                        console.error('[aperçu document] zoom', e);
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
                                        console.error('[aperçu] page suivante', e);
                                        this.erreur = e.message ?? String(e);
                                    }
                                },
                                async pagePrecedente() {
                                    try {
                                        const apercu = this.instance();
                                        await apercu.pagePrecedente();
                                        this.pageActuelle = apercu.pageActuelle;
                                    } catch (e) {
                                        console.error('[aperçu] page précédente', e);
                                        this.erreur = e.message ?? String(e);
                                    }
                                },
                            }"
                            x-init="init()"
                        >
                            <x-apercu.barre-outils
                                variant="panneau"
                                :nom-fichier="$this->brouillon->nom_original"
                                agrandir-evenement="apercu-agrandi"
                            />
                            <x-apercu.visionneuse id="apercu-document" hauteur="h-74" />
                        </div>

                        {{-- Ouvre l'aperçu agrandi avec sa propre visionneuse. --}}
                        {{-- Applique la même protection que pour la miniature. --}}
                        <div
                            wire:key="apercu-agrandi-{{ $this->brouillon->id }}"
                            wire:ignore
                            x-data="{
                                erreur: null,
                                zoom: 100,
                                url: @js(route('apercus.manifeste', ['brouillon', $this->brouillon->id])),
                                pageActuelle: 1,
                                numPages: 1,
                                instance() {
                                    const apercu = window.DocumentPreview.obtenir(this.url + ':agrandi');
                                    apercu.boite = document.getElementById('apercu-agrandi-corps');
                                    apercu.conteneur = document.getElementById('apercu-agrandi-conteneur');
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
                                        console.error('[aperçu agrandi]', e);
                                        this.erreur = e.message ?? String(e);
                                    }
                                },
                                async zoomer(nouveauZoom) {
                                    this.zoom = nouveauZoom;

                                    try {
                                        await this.instance().zoomer(this.zoom);
                                    } catch (e) {
                                        console.error('[aperçu agrandi] zoom', e);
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
                                        console.error('[aperçu] page suivante', e);
                                        this.erreur = e.message ?? String(e);
                                    }
                                },
                                async pagePrecedente() {
                                    try {
                                        const apercu = this.instance();
                                        await apercu.pagePrecedente();
                                        this.pageActuelle = apercu.pageActuelle;
                                    } catch (e) {
                                        console.error('[aperçu] page précédente', e);
                                        this.erreur = e.message ?? String(e);
                                    }
                                },
                            }"
                            x-on:modal-show.document="if ($event.detail.name === 'apercu-agrandi') { rendre(); }"
                        >
                            {{-- Impose la hauteur sur la fenêtre elle-même, comme sur la fiche du courrier. --}}
                            {{-- Évite de forcer l'affichage, qui laisserait la fenêtre fermée réserver sa hauteur. --}}
                            <flux:modal name="apercu-agrandi" variant="bare" class="h-[88vh]! max-h-[88vh]! w-full! max-w-7xl! overflow-hidden! rounded-xl! bg-white! p-0! shadow-lg!">
                                <div class="flex h-full min-h-0 flex-col">
                                    <x-apercu.barre-outils
                                        variant="modale"
                                        :nom-fichier="$this->brouillon->nom_original"
                                        fermer-modale="apercu-agrandi"
                                    />

                                    <div class="flex min-h-0 flex-1 flex-col min-[900px]:flex-row">
                                        <x-apercu.visionneuse id="apercu-agrandi" grandir />
                                        <div class="h-64 shrink-0 min-[900px]:h-auto min-[900px]:w-90">
                                            <x-apercu.panneau-correspondance
                                                :objet="$form->objet"
                                                :expediteur-nom="$form->expediteur_nom"
                                                :expediteur-organisation="$form->expediteur_organisation"
                                                :expediteur-adresse="$form->expediteur_adresse"
                                                :expediteur-telephone="$form->expediteur_telephone"
                                                :expediteur-email="$form->expediteur_email"
                                                :destinataire="$form->destinataire"
                                                :date="$form->date_mouvement"
                                                :nom-fichier="$this->brouillon->nom_original"
                                                :taille-fichier="$this->brouillon->taille"
                                            />
                                        </div>
                                    </div>
                                </div>
                            </flux:modal>
                        </div>
                @else
                    <div class="flex h-74 flex-col items-center justify-center gap-2 rounded-lg border border-dashed border-brand-border bg-white text-center">
                        <flux:icon.document class="size-8 text-brand-text-muted" />
                        <span class="text-sm text-brand-text-secondary">{{ __('Aucun document pour l\'instant') }}</span>
                    </div>
                @endif
            </div>

        </div>
    </form>
    </div>
    @endif
</section>
