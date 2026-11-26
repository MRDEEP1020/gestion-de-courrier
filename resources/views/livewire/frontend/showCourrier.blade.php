@php $courrier = $this->courrier; @endphp

{{-- Affiche la fiche d'un courrier : un en-tête d'actions, des onglets à gauche et un panneau d'aperçu à droite. --}}
@assets
    @vite('resources/js/document-preview.js')
@endassets

<section class="w-full" x-data="{ onglet: @js($ongletInitial) }">
    {{-- Accès limité (lien d'e-mail sans connexion) : pas de navigation vers le reste de GEC. --}}
    @unless ($this->accesRestreint)
        <flux:breadcrumbs>
            <flux:breadcrumbs.item href="{{ route('dashboard') }}" wire:navigate>{{ __('Accueil') }}</flux:breadcrumbs.item>
            <flux:breadcrumbs.item :href="route('courriers.rechercher')" wire:navigate>{{ __('Courriers') }}</flux:breadcrumbs.item>
            <flux:breadcrumbs.item>{{ __('Détail du courrier') }}</flux:breadcrumbs.item>
        </flux:breadcrumbs>
    @endunless

    <div class="mt-3 flex flex-wrap items-start justify-between gap-4">
        <div class="flex items-center gap-3">
            <div class="flex size-11 shrink-0 items-center justify-center rounded-full bg-brand-accent text-white">
                <flux:icon.envelope class="size-5" />
            </div>
            <div>
                <div class="flex flex-wrap items-center gap-2">
                    {{-- Affiche le dossier de classement en préfixe du numéro, sous la forme « Dossier/Référence ». --}}
                    <flux:heading level="1" class="uppercase">
                        @if ($courrier->dossierClassement)
                            <span class="text-zinc-400 dark:text-zinc-500">{{ $courrier->dossierClassement->nom }}/</span>
                        @endif
                        {{ $courrier->numero_reference }}
                    </flux:heading>
                    <x-statut-badge :statut="$courrier->statut" />
                    {{-- Affiche le chronomètre de traitement à côté du statut, avec les mêmes couleurs. --}}
                    <x-chronometre :courrier="$courrier" />
                </div>
                <flux:subheading>
                    {{ $courrier->expediteur_organisation ?: $courrier->expediteur_nom ?: __('-') }}
                    · {{ $courrier->service?->nom ?? __('pas encore transféré') }}
                    · {{ $courrier->date_mouvement->format('d/m/Y') }}
                </flux:subheading>
                @if ($courrier->numero_tampon_detecte && $courrier->numero_tampon_detecte !== $courrier->numero_reference)
                    <flux:text class="mt-1 text-xs text-brand-warning">
                        {{ __('Numéro détecté sur le tampon (indicatif - à vérifier)') }} : {{ $courrier->numero_tampon_detecte }}
                    </flux:text>
                @endif
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            @unless ($this->accesRestreint)
                <flux:button variant="outline" icon="arrow-left" :href="route('courriers.rechercher')" wire:navigate>
                    {{ __('Retour à la liste') }}
                </flux:button>
            @endunless
            @if ($this->peutModifier)
                <flux:button variant="primary" icon="pencil-square" :href="route('courriers.modifier', $courrier->id)" wire:navigate>
                    {{ __('Modifier') }}
                </flux:button>
            @endif
            {{-- Affiche les actions de l'étape en cours, définies dans le partiel. --}}
            @include('partials.circuit-actions')
        </div>
    </div>

    {{-- Affiche tout de suite le motif d'un renvoi pour correction, d'après la dernière entrée de l'historique. --}}
    {{-- Service de suivi, en lecture seule. --}}
    @if (in_array(auth()->id(), $courrier->idsResponsablesSuivi(), true) && auth()->id() !== $courrier->service?->responsable_id)
        <flux:callout variant="secondary" icon="eye" class="mt-4">
            <flux:callout.heading>{{ __('Vous suivez ce courrier') }}</flux:callout.heading>
            <flux:callout.text>{{ __('Il a été transmis par votre service à :service. Vous le consultez en lecture seule et êtes prévenu à chaque étape.', ['service' => $courrier->service?->nom ?? '-']) }}</flux:callout.text>
        </flux:callout>
    @endif

    @php $derniereEntreeHistorique = $courrier->historiques->first(); @endphp
    @if ($derniereEntreeHistorique?->action === 'validation_refusee')
        <flux:callout variant="warning" icon="arrow-uturn-left" class="mt-4">
            <flux:callout.heading>{{ __('Renvoyé pour correction') }}</flux:callout.heading>
            <flux:callout.text>
                {{ __('Motif indiqué par :nom :', ['nom' => $derniereEntreeHistorique->auteur?->name ?? __('le responsable')]) }}
                <strong>{{ $derniereEntreeHistorique->commentaire }}</strong>
            </flux:callout.text>
        </flux:callout>
    @endif

    {{-- Rappelle dans l'en-tête ce que la personne doit faire maintenant, sans ouvrir l'onglet. --}}
    @php $transfertEnTete = $courrier->dernierTransfert; @endphp
    @if ($courrier->statut === 'en_attente_de_transfert' && $transfertEnTete?->estRefuse())
        <flux:callout variant="warning" icon="arrow-uturn-left" class="mt-4">
            <flux:callout.heading>{{ __('Refusé par le service :service', ['service' => $transfertEnTete->service?->nom]) }}</flux:callout.heading>
            <flux:callout.text>
                {{ $transfertEnTete->decidePar?->name }}, {{ $transfertEnTete->decide_le?->format('d/m/Y H:i') }} -
                {{ __('Motif') }} : <strong>{{ $transfertEnTete->motif_refus }}</strong>
            </flux:callout.text>
        </flux:callout>
    @elseif ($courrier->statut === 'en_cours_de_transfert' && $this->peutDeciderTransfert)
        <flux:callout icon="inbox-arrow-down" class="mt-4">
            <flux:callout.heading>{{ __('Courrier transféré à votre service') }}</flux:callout.heading>
            <flux:callout.text>
                {{ __(':agent a transféré ce courrier à votre service le :date. Acceptez-le pour afficher son contenu et recevoir l\'original papier, ou refusez-le s\'il ne concerne pas votre service.', ['agent' => $transfertEnTete?->transferePar?->name ?? __('L\'accueil'), 'date' => $transfertEnTete?->created_at?->format('d/m/Y H:i')]) }}
            </flux:callout.text>
        </flux:callout>
    {{-- Annonce à chacun l'étape suivante de la décharge : remise, signature, puis affectation. --}}
    @elseif ($courrier->statut === 'enregistre' && $transfertEnTete?->estAccepte() && ! $courrier->dechargeTerminee())
        @if ($this->peutMarquerOriginalRemis)
            <flux:callout icon="document-check" class="mt-4">
                <flux:callout.heading>{{ __('Accepté par le service :service', ['service' => $transfertEnTete->service?->nom]) }}</flux:callout.heading>
                <flux:callout.text>{{ __('Remettez-lui l\'original papier, puis confirmez la remise : le service pourra ensuite signer sa réception et affecter le courrier.') }}</flux:callout.text>
            </flux:callout>
        @elseif ($this->peutAffecter || $this->peutSignerReception)
            <flux:callout icon="document-check" class="mt-4">
                @if (! $transfertEnTete->original_remis_le)
                    <flux:callout.heading>{{ __('En attente de l\'original papier') }}</flux:callout.heading>
                    <flux:callout.text>{{ __('L\'accueil doit d\'abord vous remettre l\'original et confirmer la remise. Vous pourrez ensuite signer sa réception, puis affecter le courrier.') }}</flux:callout.text>
                @elseif ($this->peutSignerReception)
                    <flux:callout.heading>{{ __('Original papier remis') }}</flux:callout.heading>
                    <flux:callout.text>{{ __('Signez la réception de l\'original pour pouvoir affecter le courrier.') }}</flux:callout.text>
                @else
                    <flux:callout.heading>{{ __('Original papier remis') }}</flux:callout.heading>
                    <flux:callout.text>{{ __('En attente de la signature de la réception par :nom avant l\'affectation.', ['nom' => ($transfertEnTete->decidePar ?? $transfertEnTete->service?->responsable)?->name ?? __('le service')]) }}</flux:callout.text>
                @endif
            </flux:callout>
        @endif
    @endif

    @include('partials.circuit-modales')

    <div class="mt-6 grid gap-6 lg:grid-cols-[minmax(0,1fr)_360px]">
        <div>
            {{-- Affiche les onglets de façon purement visuelle, sans retirer aucun champ de la page. --}}
            {{-- Cache la barre de défilement horizontale native de la rangée d'onglets, qui ressortait en rouge. --}}
            <div class="overflow-x-auto border-b border-brand-border [-ms-overflow-style:none] [scrollbar-width:none] [&::-webkit-scrollbar]:hidden">
                <nav class="flex min-w-max items-center gap-1">
                    <button type="button" x-on:click="onglet = 'general'" :class="onglet === 'general' ? 'border-brand-accent text-brand-accent' : 'border-transparent text-brand-text-secondary hover:border-zinc-300 hover:text-brand-text-primary'" class="-mb-px flex items-center gap-1.5 border-b-2 px-3 py-2.5 text-sm font-medium transition-colors">
                        <flux:icon.document-text class="size-4" />
                        {{ __('Général') }}
                    </button>
                    {{-- Affiche les onglets « Pièces jointes » et « Historique » selon leur privilège de lecture. --}}
                    @if ($this->droits['voirPiecesJointes'])
                        <button type="button" x-on:click="onglet = 'pieces-jointes'" :class="onglet === 'pieces-jointes' ? 'border-brand-accent text-brand-accent' : 'border-transparent text-brand-text-secondary hover:border-zinc-300 hover:text-brand-text-primary'" class="-mb-px flex items-center gap-1.5 border-b-2 px-3 py-2.5 text-sm font-medium transition-colors">
                            <flux:icon.paper-clip class="size-4" />
                            {{ __('Pièces jointes') }} ({{ $courrier->piecesJointes->count() }})
                        </button>
                    @endif
                    {{-- Renomme l'onglet du circuit, qui n'affiche plus que la décharge, en gardant sa clé pour les liens existants. --}}
                    <button type="button" x-on:click="onglet = 'circuit'" :class="onglet === 'circuit' ? 'border-brand-accent text-brand-accent' : 'border-transparent text-brand-text-secondary hover:border-zinc-300 hover:text-brand-text-primary'" class="-mb-px flex items-center gap-1.5 border-b-2 px-3 py-2.5 text-sm font-medium transition-colors">
                        <flux:icon.document-check class="size-4" />
                        {{ __('Décharge') }}
                    </button>
                    @if ($this->droits['voirHistorique'])
                        <button type="button" x-on:click="onglet = 'historique'" :class="onglet === 'historique' ? 'border-brand-accent text-brand-accent' : 'border-transparent text-brand-text-secondary hover:border-zinc-300 hover:text-brand-text-primary'" class="-mb-px flex items-center gap-1.5 border-b-2 px-3 py-2.5 text-sm font-medium transition-colors">
                            <flux:icon.clock class="size-4" />
                            {{ __('Historique') }}
                        </button>
                    @endif
                    {{-- Désactive les onglets « Réponses » et « Commentaires » de la maquette quand rien ne les alimente. --}}
                    <flux:tooltip content="{{ __('Bientôt disponible') }}">
                        <button type="button" disabled class="-mb-px flex items-center gap-1.5 border-b-2 border-transparent px-3 py-2.5 text-sm font-medium text-brand-text-secondary opacity-50">
                            <flux:icon.chat-bubble-left-right class="size-4" />
                            {{ __('Réponses') }}
                        </button>
                    </flux:tooltip>
                    {{-- Affiche l'onglet réel des commentaires. --}}
                    @if ($this->peutCommenter)
                        <button type="button" x-on:click="onglet = 'commentaires'" :class="onglet === 'commentaires' ? 'border-brand-accent text-brand-accent' : 'border-transparent text-brand-text-secondary hover:border-zinc-300 hover:text-brand-text-primary'" class="-mb-px flex items-center gap-1.5 border-b-2 px-3 py-2.5 text-sm font-medium transition-colors">
                            <flux:icon.chat-bubble-bottom-center-text class="size-4" />
                            {{ __('Commentaires') }}
                            @if ($this->commentaires->isNotEmpty())
                                <span class="rounded-full bg-brand-accent-pale px-1.5 text-xs text-brand-accent-medium">{{ $this->commentaires->count() }}</span>
                            @endif
                        </button>
                    @endif
                </nav>
            </div>

            {{-- ===== Onglet général ===== --}}
            <div x-show="onglet === 'general'" x-cloak class="mt-4 space-y-6">
                <div class="rounded-2xl border border-brand-border bg-white p-5 shadow-sm dark:border-zinc-700 dark:bg-zinc-900">
                    <div class="mb-4 flex flex-wrap items-center gap-2">
                        <flux:icon.information-circle class="size-4 text-brand-accent" />
                        <flux:heading level="3">{{ __('Informations générales') }}</flux:heading>
                        {{-- Place ici l'impression du bordereau, qui n'est plus dans l'en-tête. --}}
                        @can('imprimerBordereau', $courrier)
                            <flux:button size="sm" variant="outline" icon="printer" class="ml-auto" :href="route('courriers.bordereau', $courrier->id)" target="_blank">
                                {{ __('Imprimer le bordereau') }}
                            </flux:button>
                        @endcan
                    </div>

                    {{-- Résume en trois colonnes les informations générales du courrier. --}}
                    <div class="grid gap-6 sm:grid-cols-3" x-data="{ copie: false }">
                        <div class="space-y-4">
                            <div>
                                <flux:text class="text-xs uppercase text-zinc-500">{{ __('N° Courrier') }}</flux:text>
                                <div class="flex items-center gap-1.5">
                                    <flux:text class="font-bold">{{ $courrier->numero_reference }}</flux:text>
                                    <button type="button" x-on:click="navigator.clipboard.writeText('{{ $courrier->numero_reference }}'); copie = true; setTimeout(() => copie = false, 1500)" aria-label="{{ __('Copier') }}" class="text-zinc-400 hover:text-zinc-600 dark:hover:text-zinc-300">
                                        <flux:icon.clipboard x-show="!copie" class="size-3.5" />
                                        <flux:icon.check x-show="copie" x-cloak class="size-3.5 text-brand-success" />
                                    </button>
                                </div>
                            </div>
                            <div>
                                <flux:text class="text-xs uppercase text-zinc-500">{{ __('Type') }}</flux:text>
                                <div class="mt-0.5">
                                    <span class="inline-flex items-center rounded-full bg-brand-accent-pale px-2 py-0.5 text-xs font-medium text-brand-accent">
                                        {{ $courrier->sens === 'entrant' ? __('Courrier entrant') : __('Courrier sortant') }}
                                    </span>
                                </div>
                            </div>
                            <div>
                                <flux:text class="text-xs uppercase text-zinc-500">{{ __('Objet') }}</flux:text>
                                <flux:text class="font-bold">{{ $courrier->objet }}</flux:text>
                            </div>
                            <div>
                                <flux:text class="text-xs uppercase text-zinc-500">{{ __('Priorité') }}</flux:text>
                                <div class="mt-0.5 flex items-center gap-1.5">
                                    <span class="size-2 rounded-full {{ match ($courrier->priorite) {
                                        'urgente' => 'bg-brand-danger',
                                        'haute' => 'bg-brand-warning',
                                        'basse' => 'bg-zinc-300',
                                        default => 'bg-brand-success',
                                    } }}"></span>
                                    <flux:text class="font-bold capitalize">{{ $courrier->priorite }}</flux:text>
                                </div>
                            </div>
                            <div>
                                <flux:text class="text-xs uppercase text-zinc-500">{{ __('Confidentialité') }}</flux:text>
                                {{-- Affiche le niveau de confidentialité comme un nombre préfixé de « Niveau ». --}}
                                <flux:text class="font-bold">{{ __('Niveau :n', ['n' => $courrier->confidentialite]) }}</flux:text>
                            </div>
                        </div>

                        <div class="space-y-4">
                            <div>
                                <flux:text class="text-xs uppercase text-zinc-500">{{ __('Statut') }}</flux:text>
                                <div class="mt-0.5"><x-statut-avec-echeance :courrier="$courrier" /></div>
                            </div>
                            <div>
                                <flux:text class="text-xs uppercase text-zinc-500">{{ __('Catégorie') }}</flux:text>
                                <flux:text class="font-bold">
                                    {{ $courrier->type_document }}
                                    @if ($courrier->sous_type_sinistre)
                                        <span class="text-zinc-400">({{ $courrier->sous_type_sinistre === 'materiel' ? __('Matériel') : __('Corporel') }})</span>
                                    @endif
                                </flux:text>
                            </div>
                            <div>
                                <flux:text class="text-xs uppercase text-zinc-500">{{ __('Service émetteur') }}</flux:text>
                                <flux:text class="font-bold">{{ $courrier->expediteur_organisation ?: $courrier->expediteur_nom ?: __('-') }}</flux:text>
                            </div>
                            <div>
                                <flux:text class="text-xs uppercase text-zinc-500">{{ __('Service destinataire') }}</flux:text>
                                {{-- Tolère l'absence de service, qu'un courrier entrant n'a pas avant son transfert. --}}
                                <flux:text class="font-bold">{{ $courrier->service?->nom ?? __('pas encore transféré') }}</flux:text>
                            </div>
                            <div>
                                <flux:text class="text-xs uppercase text-zinc-500">{{ __('Date de réception') }}</flux:text>
                                <flux:text class="font-bold">{{ $courrier->date_mouvement->format('d/m/Y') }}</flux:text>
                            </div>
                        </div>

                        <div class="space-y-4">
                            <div>
                                <flux:text class="text-xs uppercase text-zinc-500">{{ __('Expéditeur') }}</flux:text>
                                <flux:text class="font-bold">{{ $courrier->expediteur_organisation ?: $courrier->expediteur_nom ?: __('-') }}</flux:text>
                                @if ($courrier->expediteur_adresse)
                                    <flux:text class="text-xs text-zinc-500">{{ $courrier->expediteur_adresse }}</flux:text>
                                @endif
                            </div>
                            <div>
                                <flux:text class="text-xs uppercase text-zinc-500">{{ __('Destinataire') }}</flux:text>
                                <flux:text class="font-bold">{{ $courrier->destinataire ?: '-' }}</flux:text>
                            </div>
                            <div>
                                <flux:text class="text-xs uppercase text-zinc-500">{{ __('Mode de réception') }}</flux:text>
                                <flux:text class="font-bold capitalize">{{ str_replace('_', ' ', $courrier->mode_reception) }}</flux:text>
                            </div>
                            <div>
                                <flux:text class="text-xs uppercase text-zinc-500">{{ __('Référence externe') }}</flux:text>
                                <flux:text class="font-bold">{{ $courrier->reference_externe ?: '-' }}</flux:text>
                            </div>
                            {{-- Montre le dossier de classement dans le résumé, qui existait déjà plus bas sur la page. --}}
                            <div>
                                <flux:text class="text-xs uppercase text-zinc-500">{{ __('Dossier') }}</flux:text>
                                <flux:text class="font-bold">{{ $courrier->dossierClassement?->nom ?? __('Non classé') }}</flux:text>
                            </div>
                        </div>
                    </div>

                    {{-- Replie les coordonnées détaillées de l'expéditeur au lieu de les masquer. --}}
                    @if ($courrier->expediteur_telephone || $courrier->expediteur_email || $courrier->expediteur_rc || $courrier->expediteur_niu)
                        <details class="mt-4">
                            <summary class="cursor-pointer text-sm text-zinc-500">{{ __('Coordonnées détaillées de l\'expéditeur') }}</summary>
                            <div class="mt-3 grid gap-4 sm:grid-cols-2">
                                @if ($courrier->expediteur_telephone)
                                    <div>
                                        <flux:text class="text-xs uppercase text-zinc-500">{{ __('Téléphone') }}</flux:text>
                                        <flux:text class="font-bold">{{ $courrier->expediteur_telephone }}</flux:text>
                                    </div>
                                @endif
                                @if ($courrier->expediteur_email)
                                    <div>
                                        <flux:text class="text-xs uppercase text-zinc-500">{{ __('Email') }}</flux:text>
                                        <flux:text class="font-bold">{{ $courrier->expediteur_email }}</flux:text>
                                    </div>
                                @endif
                                @if ($courrier->expediteur_rc)
                                    <div>
                                        <flux:text class="text-xs uppercase text-zinc-500">{{ __('RC') }}</flux:text>
                                        <flux:text class="font-bold">{{ $courrier->expediteur_rc }}</flux:text>
                                    </div>
                                @endif
                                @if ($courrier->expediteur_niu)
                                    <div>
                                        <flux:text class="text-xs uppercase text-zinc-500">{{ __('NIU') }}</flux:text>
                                        <flux:text class="font-bold">{{ $courrier->expediteur_niu }}</flux:text>
                                    </div>
                                @endif
                            </div>
                        </details>
                    @endif
                </div>

                <div class="rounded-2xl border border-brand-border bg-white p-5 shadow-sm dark:border-zinc-700 dark:bg-zinc-900">
                    <div class="mb-4 flex items-center gap-2">
                        <flux:icon.map class="size-4 text-brand-accent" />
                        <flux:heading level="3">{{ __('Parcours du courrier') }}</flux:heading>
                    </div>
                    {{-- Affiche les étapes d'après le statut réel, sans bouton ni transition ici. --}}
                    {{-- Garde cochées les étapes franchies avant une piste annexe, comme le transfert, l'attente ou le rejet. --}}
                    {{-- Donne aux étapes une largeur fixe et aux traits une largeur extensible, pour que tout tienne dans la carte. --}}
                    <div class="flex items-start overflow-x-auto pb-2">
                        @foreach ($this->etapesParcours as $etape)
                            <div class="flex w-20 shrink-0 flex-col items-center text-center">
                                <span class="flex size-8 shrink-0 items-center justify-center rounded-full text-xs font-semibold {{ match (true) {
                                    $loop->first && $etape['atteinte'] => 'bg-brand-success text-white',
                                    $etape['atteinte'] || $etape['courante'] => 'bg-brand-accent text-white',
                                    default => 'bg-brand-disabled-bg text-brand-disabled-text',
                                } }}">
                                    @if ($etape['atteinte'] || $etape['courante'])
                                        <flux:icon.check class="size-4" />
                                    @else
                                        <flux:icon.clock class="size-4" />
                                    @endif
                                </span>
                                <span class="mt-1 w-full text-xs font-medium {{ $etape['atteinte'] || $etape['courante'] ? 'text-brand-text-primary' : 'text-brand-text-muted' }}">{{ $etape['libelle'] }}</span>
                                <span class="w-full text-xs {{ $etape['courante'] ? 'text-brand-warning' : 'text-brand-text-muted' }}">{{ $etape['sousLibelle'] }}</span>
                                @if ($etape['precision'])
                                    <span class="w-full text-xs italic text-brand-text-muted">{{ $etape['precision'] }}</span>
                                @endif
                            </div>
                            @if (! $loop->last)
                                <div class="mx-1 mt-4 h-px min-w-3 flex-1 {{ $etape['atteinte'] ? 'bg-brand-accent' : 'bg-brand-border' }}"></div>
                            @endif
                        @endforeach
                    </div>
                    @if (in_array($courrier->statut, ['rejete', 'en_attente_information', 'en_attente_de_transfert', 'en_cours_de_transfert'], true))
                        <flux:text class="mt-2 text-xs text-zinc-500">
                            {{ __('Statut actuel hors du parcours standard ci-dessus') }} : <x-statut-badge :statut="$courrier->statut" />
                        </flux:text>
                    @endif
                </div>

                <div class="rounded-2xl border border-brand-border bg-white p-5 shadow-sm dark:border-zinc-700 dark:bg-zinc-900">
                    <div class="mb-4 flex items-center gap-2">
                        <flux:icon.squares-2x2 class="size-4 text-brand-accent" />
                        <flux:heading level="3">{{ __('Détails complémentaires') }}</flux:heading>
                    </div>

                    {{-- Affiche les champs de la fiche de détail, modifiables dans le formulaire d'édition. --}}
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="flex items-start gap-2">
                            <flux:icon.folder class="mt-0.5 size-4 shrink-0 text-zinc-400" />
                            <div>
                                <flux:text class="text-xs uppercase text-zinc-500">{{ __('Dossier lié') }}</flux:text>
                                <flux:text>{{ $courrier->dossierClassement?->nom ?? __('Non classé') }}</flux:text>
                                @if ($courrier->dossier_reference)
                                    <flux:text class="block text-xs text-zinc-400">{{ __('Réf. externe : :ref', ['ref' => $courrier->dossier_reference]) }}</flux:text>
                                @endif
                            </div>
                        </div>
                        <div class="flex items-start gap-2">
                            <flux:icon.calendar class="mt-0.5 size-4 shrink-0 text-zinc-400" />
                            <div>
                                <flux:text class="text-xs uppercase text-zinc-500">{{ __('Date de traitement prévue') }}</flux:text>
                                {{-- Affiche la date limite réelle, pas seulement l'échéance saisie. --}}
                                @php $statutDelai = app(\App\Services\SlaCalculatorService::class)->calculerStatutDelai($courrier); @endphp
                                <flux:text class="flex flex-wrap items-center gap-2">
                                    {{ $courrier->date_limite?->format('d/m/Y') ?: '-' }}
                                    @if ($statutDelai === \App\Services\SlaCalculatorService::EN_RETARD)
                                        <flux:badge size="sm" color="red">{{ __('En retard') }}</flux:badge>
                                    @elseif ($statutDelai === \App\Services\SlaCalculatorService::A_RISQUE)
                                        <flux:badge size="sm" color="amber">{{ __('Bientôt en retard') }}</flux:badge>
                                    @endif
                                </flux:text>
                            </div>
                        </div>
                        <div class="flex items-start gap-2">
                            <flux:icon.user class="mt-0.5 size-4 shrink-0 text-zinc-400" />
                            {{-- Affiche le titre du chef de l'entité au lieu de « collaborateur assigné ». --}}
                            @php
                                $affecte = $courrier->affectationCourante?->collaborateur;
                                $affecteEstChef = $affecte && $courrier->service?->responsable_id === $affecte->id;
                            @endphp
                            <div>
                                <flux:text class="text-xs uppercase text-zinc-500">{{ $affecteEstChef ? $courrier->service->titreChef() : __('Collaborateur assigné') }}</flux:text>
                                <flux:text>{{ $affecte?->name ?? '-' }}</flux:text>
                            </div>
                        </div>
                        {{-- Rappelle l'origine du délai et l'échéance exacte, le chronomètre étant dans l'en-tête. --}}
                        <div class="flex items-start gap-2">
                            <flux:icon.clock class="mt-0.5 size-4 shrink-0 text-zinc-400" />
                            <div>
                                <flux:text class="text-xs uppercase text-zinc-500">{{ __('SLA') }}</flux:text>
                                <flux:text>
                                    @if ($courrier->chrono_fin_le)
                                        {{ __('délai fixé par le responsable') }} - {{ $courrier->chrono_fin_le->format('d/m/Y H:i') }}
                                    @else
                                        {{ __('délai SLA : :duree', ['duree' => trans_choice(':n jour|:n jours', \App\Services\SlaCalculatorService::delaiJours($courrier->sla_jours, $courrier->type_document), ['n' => \App\Services\SlaCalculatorService::delaiJours($courrier->sla_jours, $courrier->type_document)])]) }}
                                    @endif
                                </flux:text>
                            </div>
                        </div>
                        {{-- Ne montre plus le « Service responsable », qui doublait le service destinataire. --}}
                        <div class="flex items-start gap-2">
                            <flux:icon.chat-bubble-bottom-center-text class="mt-0.5 size-4 shrink-0 text-zinc-400" />
                            <div>
                                <flux:text class="text-xs uppercase text-zinc-500">{{ __('Motif / Commentaire') }}</flux:text>
                                <flux:text>{{ $courrier->note_interne ?: '-' }}</flux:text>
                            </div>
                        </div>
                    </div>

                    {{-- Réserve tout le bloc d'OCR, de classement et de mots-clés à un seul privilège. --}}
                    @if ($this->droits['voirTraitementDocument'])
                    <flux:separator text="{{ __('Document principal (numérisation)') }}" class="mt-6" />
                    <div class="mt-3 flex flex-wrap items-center gap-3">
                        {{-- Habille le statut OCR directement avec les couleurs de la marque. --}}
                        <span class="{{ match ($courrier->ocr_statut) {
                            'reussi' => 'bg-brand-success-light text-brand-success-dark',
                            'en_cours' => 'bg-brand-info-light text-brand-info-dark',
                            'echec_qualite', 'echec' => 'bg-brand-danger-light text-brand-danger-dark',
                            default => 'bg-brand-disabled-bg text-brand-disabled-text',
                        } }} inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium capitalize">
                            {{ str_replace('_', ' ', $courrier->ocr_statut) }}
                        </span>

                        @if ($courrier->ocr_confiance !== null)
                            <flux:text class="text-sm text-zinc-500">{{ __('confiance') }} {{ $courrier->ocr_confiance }} %</flux:text>
                        @endif

                        @if ($courrier->ocr_statut === 'en_cours')
                            <flux:text class="text-sm text-zinc-500">{{ __('traitement en cours - la fiche se mettra à jour automatiquement') }}</flux:text>
                        @endif

                        {{-- Permet de renumériser avec le droit de modifier le courrier et de numériser. --}}
                        @can('renumeriser', $courrier)
                            @if ($courrier->ocr_statut !== 'reussi')
                                <flux:button :href="route('courriers.numeriser', $courrier->id)" wire:navigate size="sm">
                                    {{ $courrier->fichier_path ? __('Re-numériser') : __('Numériser') }}
                                </flux:button>
                            @endif
                        @endcan
                    </div>

                    {{-- Réserve le texte OCR à son privilège. --}}
                    @if ($courrier->texte_ocr && $this->droits['voirTexteOcr'])
                        <details class="mt-3">
                            <summary class="cursor-pointer text-sm text-zinc-500">
                                {{ __('Texte extrait (OCR)') }}
                                <span class="text-zinc-400">- {{ mb_strlen($courrier->texte_ocr) }} {{ __('caractères') }}@if ($courrier->ocr_traite_le), {{ __('extrait le') }} {{ $courrier->ocr_traite_le->format('d/m/Y à H:i') }}@endif</span>
                            </summary>
                            <flux:text class="mt-2 text-xs text-zinc-500">
                                {{ __('Texte brut reconnu automatiquement, utilisé pour la recherche. Il peut contenir des erreurs de lecture - le document original fait foi.') }}
                            </flux:text>
                            {{-- Affiche le texte lisible mais non copiable, comme l'aperçu sécurisé. --}}
                            <pre data-document-protege x-on:copy.prevent x-on:cut.prevent x-on:contextmenu.prevent class="mt-2 max-h-72 select-none overflow-auto whitespace-pre-wrap rounded-lg bg-zinc-50 p-3 font-mono text-sm leading-relaxed text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300">{{ $courrier->texte_ocr }}</pre>
                        </details>
                    @endif

                    <flux:separator text="{{ __('Classement') }}" class="mt-6" />

                    @if ($courrier->classement_statut === 'propose')
                        <flux:callout variant="secondary" icon="sparkles">
                            <flux:callout.heading>{{ __('Le système propose un classement') }}</flux:callout.heading>
                            <flux:callout.text>
                                @if ($courrier->type_document_propose)
                                    {{ __('Type') }} : <strong>{{ $courrier->type_document_propose }}</strong>
                                    @if ($courrier->type_document_propose !== $courrier->type_document)<span class="text-zinc-500">({{ __('saisi') }} : {{ $courrier->type_document }})</span>@endif
                                    <br>
                                @endif
                                @if ($courrier->servicePropose)
                                    {{ __('Service') }} : <strong>{{ $courrier->servicePropose->nom }}</strong>
                                    {{-- Se contente de la proposition quand le courrier n'a pas encore de service. --}}
                                    @if ($courrier->service && $courrier->service_propose_id !== $courrier->service_id)<span class="text-zinc-500">({{ __('saisi') }} : {{ $courrier->service->nom }})</span>@endif
                                    <br>
                                @endif
                                @if ($courrier->regleClassement)
                                    <span class="text-xs text-zinc-500">{{ __('règle') }} « {{ $courrier->regleClassement->nom }} »</span>
                                @else
                                    <span class="text-xs text-zinc-500">{{ __('proposé automatiquement - voir le détail dans l\'historique') }}</span>
                                @endif
                            </flux:callout.text>
                            @if ($this->droits['validerClassement'])
                                <x-slot name="actions">
                                    <flux:button size="sm" variant="primary" wire:click="validerClassement">{{ __('Valider') }}</flux:button>
                                    <flux:button size="sm" variant="ghost" wire:click="ignorerClassement">{{ __('Ignorer') }}</flux:button>
                                </x-slot>
                            @endif
                        </flux:callout>
                    @elseif ($courrier->classement_statut === 'valide')
                        <flux:text class="text-sm text-zinc-500">{{ __('Classement automatique validé.') }}</flux:text>
                    @elseif ($courrier->classement_statut === 'ignore')
                        <flux:text class="text-sm text-zinc-500">{{ __('Proposition automatique ignorée - valeurs saisies conservées.') }}</flux:text>
                    @elseif ($courrier->classement_analyse_le === null)
                        <flux:text class="text-sm text-zinc-500">
                            <flux:icon name="arrow-path" class="mr-1 inline size-4 animate-spin" />
                            {{ __('Analyse automatique en attente de traitement - la fiche se mettra à jour automatiquement.') }}
                        </flux:text>
                    @else
                        <flux:text class="text-sm text-zinc-500">
                            {{ __('Aucune règle de classement ne correspond.') }}
                            <span class="text-xs text-zinc-400">({{ __('analysé le') }} {{ $courrier->classement_analyse_le->format('d/m/Y à H:i') }})</span>
                        </flux:text>
                    @endif

                    <div class="mt-3 flex flex-wrap items-center gap-2">
                        <flux:text class="text-xs uppercase text-zinc-500">{{ __('Mots-clés') }}</flux:text>
                        @forelse ($courrier->motsCles as $motCle)
                            <span class="{{ match ($motCle->pivot->source) {
                                'manuel' => 'bg-brand-info-light text-brand-info-dark',
                                'regle' => 'bg-brand-success-light text-brand-success-dark',
                                default => 'bg-brand-disabled-bg text-brand-disabled-text',
                            } }} inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium">
                                {{ $motCle->libelle }}
                                @if ($this->droits['gererMotsCles'])
                                    <button type="button" wire:click="retirerMotCle({{ $motCle->id }})" class="ml-1 opacity-60 hover:opacity-100" title="{{ __('Retirer') }}">×</button>
                                @endif
                            </span>
                        @empty
                            <flux:text class="text-sm text-zinc-400">{{ __('aucun') }}</flux:text>
                        @endforelse
                    </div>

                    @if ($this->droits['gererMotsCles'])
                        <form wire:submit="ajouterMotCle" class="mt-2 flex items-start gap-2">
                            <flux:input wire:model="nouveauMotCle" size="sm" placeholder="{{ __('Ajouter un mot-clé') }}" class="max-w-xs" />
                            <flux:button size="sm" type="submit">{{ __('Ajouter') }}</flux:button>
                        </form>
                        <flux:error name="nouveauMotCle" class="mt-1" />
                    @endif
                    @endif
                </div>
            </div>

            {{-- ===== Onglet des pièces jointes ===== --}}
            @if ($this->droits['voirPiecesJointes'])
            <div x-show="onglet === 'pieces-jointes'" x-cloak class="mt-4 rounded-2xl border border-brand-border bg-white p-5 shadow-sm dark:border-zinc-700 dark:bg-zinc-900">
                @if ($courrier->piecesJointes->isEmpty())
                    <flux:text class="text-zinc-500">{{ __('Aucune pièce jointe pour ce courrier.') }}</flux:text>
                @else
                    {{-- Consulte en aperçu sécurisé, avec le nom seul tant que le contenu est masqué. --}}
                    <ul class="space-y-2">
                        @foreach ($courrier->piecesJointes as $pieceJointe)
                            <li class="flex items-center gap-2">
                                <flux:icon name="paper-clip" class="size-4 shrink-0 text-zinc-400" />
                                @if ($this->peutVoirContenu)
                                    <x-apercu.piece-jointe :piece-jointe="$pieceJointe" suffixe="onglet" :reference="$courrier->numero_reference" />
                                @else
                                    <span>{{ $pieceJointe->nom_original }}</span>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
            @endif

            {{-- ===== Onglet de la décharge ===== --}}
            <div x-show="onglet === 'circuit'" x-cloak class="mt-4 rounded-2xl border border-brand-border bg-white p-5 shadow-sm dark:border-zinc-700 dark:bg-zinc-900">
                @php $affectationCourante = $courrier->affectationCourante; @endphp

                <flux:text class="text-sm">
                    @if ($affectationCourante)
                        {{ __('Affecté à') }} <strong>{{ $affectationCourante->collaborateur->name }}</strong>
                        <span class="text-zinc-500">
                            - {{ __('par') }} {{ $affectationCourante->affectePar?->name ?? __('système') }},
                            {{ $affectationCourante->created_at->format('d/m/Y H:i') }}
                        </span>
                    @else
                        <span class="text-zinc-400">{{ __('Pas encore affecté.') }}</span>
                    @endif
                </flux:text>

                {{-- Transfère directement au service, qui accepte avec une décharge numérotée ou refuse avec un motif. --}}
                @php $transfert = $courrier->dernierTransfert; @endphp

                {{-- Garde les actions de l'étape dans l'en-tête et leurs fenêtres hors des onglets. --}}
                <flux:text class="mt-2 flex items-center gap-1.5 text-sm text-zinc-500">
                    <flux:icon.arrow-up-circle class="size-4 shrink-0" />
                    {{ $this->accesRestreint ? __('Les actions de l\'étape en cours sont en haut de la page.') : __('Les actions de l\'étape en cours sont en haut de la page, à côté de « Retour à la liste ».') }}
                </flux:text>

                @if ($courrier->statut === 'en_cours_de_transfert' && ! $this->peutDeciderTransfert)
                    <flux:text class="mt-3 text-sm text-zinc-500">
                        {{ __('Transféré au service :service le :date - en attente de son acceptation.', ['service' => $transfert?->service?->nom ?? $courrier->service?->nom, 'date' => $transfert?->created_at?->format('d/m/Y H:i')]) }}
                    </flux:text>
                @endif

                {{-- Présente la décharge du transfert accepté comme un document, avec la remise de l'original. --}}
                @if ($transfert?->estAccepte())
                    <div class="mt-3 overflow-hidden rounded-xl border border-brand-border bg-white text-sm shadow-sm dark:border-zinc-700 dark:bg-zinc-900">
                        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-brand-border bg-brand-surface-soft px-4 py-3 dark:border-zinc-500">
                            <div class="flex items-center gap-2">
                                <flux:icon.document-check class="size-5 text-brand-navy dark:text-zinc-300" />
                                <div>
                                    <div class="text-xs font-semibold uppercase tracking-widest text-brand-navy dark:text-zinc-300">{{ __('Décharge') }}</div>
                                    <div class="font-semibold">{{ __('N° :numero', ['numero' => $transfert->numero_decharge]) }}</div>
                                </div>
                            </div>
                            @if ($transfert->original_remis_le && $transfert->reception_signee_le)
                                <span class="inline-flex items-center gap-1 rounded-md bg-brand-success-light px-2 py-0.5 text-xs font-semibold text-brand-success-dark">
                                    {{-- Réserve la signature au destinataire. --}}
                                    <flux:icon.pencil-square class="size-3.5" /> {{ __('Signée par le destinataire') }}
                                </span>
                            @elseif ($transfert->original_remis_le)
                                <span class="inline-flex items-center gap-1 rounded-md bg-brand-success-light px-2 py-0.5 text-xs font-semibold text-brand-success-dark">
                                    <flux:icon.check class="size-3.5" /> {{ __('Original remis') }}
                                </span>
                            @else
                                <span class="inline-flex items-center rounded-md bg-brand-warning-light px-2 py-0.5 text-xs font-semibold text-brand-warning-dark">{{ __('Original à remettre') }}</span>
                            @endif
                        </div>

                        <dl class="grid gap-3 px-4 py-3 sm:grid-cols-2">
                            <div>
                                <dt class="text-xs font-semibold uppercase tracking-wide text-zinc-500">{{ __('Remis par - Service Courrier') }}</dt>
                                <dd class="mt-0.5 font-medium">{{ ($transfert->originalRemisPar ?? $transfert->transferePar)?->name ?? __('-') }}</dd>
                                {{-- Laisse l'accueil confirmer la remise sans signer. --}}
                                @if ($transfert->original_remis_le)
                                    <dd class="mt-1 flex items-center gap-1.5 text-xs font-medium text-brand-success-dark">
                                        <flux:icon.check-circle class="size-3.5 shrink-0" />
                                        {{ __('Remise confirmée le :date', ['date' => $transfert->original_remis_le->format('d/m/Y à H:i')]) }}
                                    </dd>
                                @else
                                    <dd class="mt-1 text-xs text-zinc-500">{{ __('Remise à confirmer') }}</dd>
                                @endif
                            </div>
                            <div>
                                <dt class="text-xs font-semibold uppercase tracking-wide text-zinc-500">{{ __('Reçu par - :service', ['service' => $transfert->service?->nom]) }}</dt>
                                <dd class="mt-0.5 font-medium">{{ ($transfert->receptionSigneePar ?? $transfert->decidePar)?->name ?? __('-') }}</dd>
                                <dd class="text-xs text-zinc-500">{{ __('transfert accepté le :date', ['date' => $transfert->decide_le?->format('d/m/Y à H:i')]) }}</dd>
                                @if ($transfert->reception_signee_le)
                                    <dd class="mt-1 flex items-center gap-1.5 text-xs font-medium text-brand-success-dark">
                                        <flux:icon.pencil-square class="size-3.5 shrink-0" />
                                        {{ __('Signé électroniquement le :date', ['date' => $transfert->reception_signee_le->format('d/m/Y à H:i')]) }}
                                    </dd>
                                @else
                                    <dd class="mt-1 text-xs text-zinc-500">{{ __('Signature en attente') }}</dd>
                                @endif
                            </div>
                        </dl>

                        <div class="flex flex-wrap items-center gap-2 border-t border-brand-border bg-brand-surface-soft px-4 py-3 dark:border-zinc-700 dark:bg-zinc-800/50">
                            <flux:button size="sm" variant="outline" icon="printer" :href="route('transferts.decharge', $transfert)" target="_blank">{{ __('Imprimer la décharge') }}</flux:button>
                            @if ($this->peutMarquerOriginalRemis)
                                <flux:modal.trigger name="remise-original-modal">
                                    <flux:button size="sm" variant="primary" icon="document-check">{{ __('Marquer l\'original comme remis') }}</flux:button>
                                </flux:modal.trigger>
                            @endif
                            @if ($this->peutSignerReception)
                                <flux:modal.trigger name="signer-reception-modal">
                                    <flux:button size="sm" variant="primary" icon="pencil-square">{{ __('Signer la réception') }}</flux:button>
                                </flux:modal.trigger>
                            @endif
                        </div>
                    </div>

                @endif

                {{-- Permet au destinataire d'un pli confidentiel de le marquer remis, avant son archivage automatique. --}}
                @if ($this->peutCloturerConfidentiel)
                    <flux:text class="mt-3 text-sm">{{ __('Pli confidentiel qui vous a été remis directement. Une fois traité, marquez-le comme remis : il sera archivé automatiquement.') }}</flux:text>
                @elseif ($courrier->confidentiel_direct && $courrier->statut === 'enregistre')
                    <flux:text class="mt-3 text-sm text-zinc-500">{{ __('Pli confidentiel envoyé directement à son destinataire - en attente de sa confirmation de remise.') }}</flux:text>
                @endif

                {{-- Informe simplement qu'on attend une autre personne. --}}
                @if ($courrier->statut === 'en_attente_signature_dg' && ! $this->peutSignerDg)
                    <flux:text class="mt-3 text-sm text-zinc-500">{{ __('En attente de la signature de la DG.') }}</flux:text>
                @elseif ($courrier->statut === 'en_attente_tresorerie' && ! $this->peutTraiterTresorerie)
                    <flux:text class="mt-3 text-sm text-zinc-500">{{ __('En attente de traitement par la trésorerie.') }}</flux:text>
                @endif
            </div>

            {{-- ===== Onglet des commentaires ===== --}}
            @if ($this->peutCommenter)
                <div x-show="onglet === 'commentaires'" x-cloak class="mt-4 space-y-4 rounded-2xl border border-brand-border bg-white p-5 shadow-sm dark:border-zinc-700 dark:bg-zinc-900">
                    @forelse ($this->commentaires as $commentaire)
                        <div class="flex gap-3" wire:key="commentaire-{{ $commentaire->id }}">
                            <flux:avatar size="sm" :name="$commentaire->auteur?->name ?? '?'" />
                            <div class="min-w-0 flex-1 rounded-xl bg-zinc-50 p-3 dark:bg-zinc-800">
                                <div class="flex flex-wrap items-baseline gap-x-2">
                                    <span class="text-sm font-semibold">{{ $commentaire->auteur?->name ?? __('Utilisateur supprimé') }}</span>
                                    <span class="text-xs text-zinc-500">{{ $commentaire->created_at->format('d/m/Y H:i') }}</span>
                                </div>
                                <p class="mt-1 whitespace-pre-line break-words text-sm">{{ $commentaire->contenu }}</p>
                            </div>
                        </div>
                    @empty
                        <flux:text class="text-sm text-zinc-500">{{ __('Aucun commentaire pour le moment.') }}</flux:text>
                    @endforelse

                    {{-- Accès limité (lien d'e-mail) : lecture des commentaires seulement. --}}
                    @unless ($this->accesRestreint)
                        <form wire:submit="commenter" class="space-y-2 border-t border-brand-border pt-4 dark:border-zinc-700">
                            <flux:textarea wire:model="nouveauCommentaire" rows="3" :placeholder="__('Écrire un commentaire…')" maxlength="2000" />
                            <flux:error name="nouveauCommentaire" />
                            <div class="flex justify-end">
                                <flux:button type="submit" size="sm" variant="primary" icon="paper-airplane">{{ __('Publier') }}</flux:button>
                            </div>
                        </form>
                    @endunless
                </div>
            @endif

            {{-- ===== Onglet de l'historique ===== sous forme de frise verticale, avec un badge coloré par catégorie d'action. --}}
            @if ($this->droits['voirHistorique'])
            <div x-show="onglet === 'historique'" x-cloak class="mt-4 rounded-2xl border border-brand-border bg-white p-5 shadow-sm dark:border-zinc-700 dark:bg-zinc-900">
                <ul class="space-y-6">
                    @foreach ($courrier->historiques as $entree)
                        <li class="relative flex gap-4">
                            @unless ($loop->last)
                                <span class="absolute left-4 top-9 h-[calc(100%-0.25rem)] w-px -translate-x-1/2 bg-brand-border dark:bg-zinc-700"></span>
                            @endunless

                            <span class="relative z-10 flex size-8 shrink-0 items-center justify-center rounded-full {{ $entree->classesIcone() }}">
                                <flux:icon :icon="$entree->icone()" class="size-4" />
                            </span>

                            <div class="min-w-0 flex-1 pb-0.5">
                                <div class="flex flex-wrap items-baseline justify-between gap-x-3">
                                    <flux:text class="font-medium text-brand-text-primary">{{ $entree->libelle() }}</flux:text>
                                    <flux:text class="shrink-0 text-xs text-brand-text-secondary">{{ $entree->created_at->format('d/m/Y à H:i') }}</flux:text>
                                </div>
                                <flux:text class="text-sm text-brand-text-secondary">{{ __('par') }} {{ $entree->auteur?->name ?? __('Système') }}</flux:text>
                                @if ($entree->commentaire)
                                    <flux:text class="mt-1.5 block rounded-lg bg-brand-surface-soft px-3 py-2 text-sm text-brand-text-primary dark:bg-zinc-800">{{ $entree->commentaire }}</flux:text>
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ul>

                {{-- Affiche le journal des consultations du courrier. --}}
                @if ($this->droits['voirConsultations'])
                    <flux:separator :text="__('Consultations')" class="mt-8" />
                    @if ($this->consultations->isEmpty())
                        <flux:text class="mt-3 text-sm text-zinc-500">{{ __('Aucune consultation enregistrée.') }}</flux:text>
                    @else
                        <div class="mt-3 overflow-x-auto">
                            <table class="w-full text-sm">
                                <thead class="border-b border-brand-border bg-brand-surface-soft text-left text-xs font-semibold uppercase tracking-wide text-zinc-500 dark:border-zinc-400 dark:text-zinc-400">
                                    <tr>
                                        <th class="whitespace-nowrap py-3 pl-4 pr-3">{{ __('Date') }}</th>
                                        <th class="py-3 pr-3">{{ __('Personne') }}</th>
                                        <th class="py-3 pr-4">{{ __('Action') }}</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-zinc-200 dark:divide-zinc-700">
                                    @foreach ($this->consultations as $consultation)
                                        <tr wire:key="consultation-{{ $consultation->id }}">
                                            <td class="whitespace-nowrap py-3 pl-4 pr-3 tabular-nums">{{ $consultation->created_at->format('d/m/Y H:i') }}</td>
                                            <td class="py-3 pr-3">{{ $consultation->utilisateur?->name ?? __('Utilisateur supprimé') }}</td>
                                            <td class="py-3 pr-4">{{ $consultation->libelle() }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                        @if ($this->consultations->count() === 50)
                            <flux:text class="mt-2 text-xs text-zinc-500">{{ __('Les 50 plus récentes - l\'historique complet est dans Administration › Sécurité & Audit.') }}</flux:text>
                        @endif
                    @endif
                @endif
            </div>
            @endif
        </div>

        {{-- Affiche toujours le panneau d'aperçu du courrier dans la colonne latérale. --}}
        <div class="sticky top-20 self-start space-y-6">
            <div x-data="squeletteMinimum()" class="rounded-2xl border border-brand-border bg-white shadow-sm dark:border-zinc-700 dark:bg-zinc-900">
                <div wire:loading.class.remove="hidden" x-ref="sentinelle" class="hidden" aria-hidden="true"></div>
                <div class="flex items-center gap-2 border-b border-brand-border p-4 dark:border-zinc-700">
                    <flux:icon.eye class="size-4 text-brand-accent" />
                    <flux:heading level="3">{{ __('Aperçu du courrier') }}</flux:heading>
                </div>

                {{-- Affiche un squelette de chargement quand le panneau se recharge en direct. --}}
                <div x-show="visible" x-cloak>
                    <x-skeleton.panel :lignes="3" />
                </div>

                <div x-show="!visible" class="p-4">
                    {{-- Masque le contenu côté serveur tant que le service n'a pas accepté le courrier. --}}
                    @if ($courrier->fichier_path && ! $this->peutVoirContenu)
                        <x-apercu.contenu-masque />
                    @elseif ($courrier->fichier_path)
                        {{-- Affiche l'aperçu sécurisé en pages filigranées, plus le fichier original. --}}
                        {{-- Réutilise la visionneuse des autres pages, avec la navigation de page. --}}
                        <div
                            wire:ignore
                            x-data="{
                                erreur: null,
                                zoom: 100,
                                pageActuelle: 1,
                                numPages: 1,
                                url: @js(route('apercus.manifeste', ['courrier', $courrier->id])),
                                instance() {
                                    const apercu = window.DocumentPreview.obtenir(this.url + ':fiche');
                                    apercu.boite = document.getElementById('apercu-fiche-corps');
                                    apercu.conteneur = document.getElementById('apercu-fiche-conteneur');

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
                                        console.error('[aperçu fiche courrier]', e);
                                        this.erreur = e.message ?? String(e);
                                    }
                                },
                                async zoomer(nouveauZoom) {
                                    this.zoom = nouveauZoom;

                                    try {
                                        await this.instance().zoomer(this.zoom);
                                    } catch (e) {
                                        console.error('[aperçu fiche courrier] zoom', e);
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
                                        console.error('[aperçu fiche courrier] page suivante', e);
                                        this.erreur = e.message ?? String(e);
                                    }
                                },
                                async pagePrecedente() {
                                    try {
                                        const apercu = this.instance();
                                        await apercu.pagePrecedente();
                                        this.pageActuelle = apercu.pageActuelle;
                                    } catch (e) {
                                        console.error('[aperçu fiche courrier] page précédente', e);
                                        this.erreur = e.message ?? String(e);
                                    }
                                },
                            }"
                            x-init="init()"
                        >
                            <x-apercu.barre-outils
                                variant="panneau"
                                :nom-fichier="basename($courrier->fichier_path)"
                                agrandir-evenement="apercu-courrier-agrandi"
                            />
                            <x-apercu.visionneuse id="apercu-fiche" />
                        </div>

                        {{-- Ouvre l'aperçu agrandi dans une fenêtre, avec sa propre visionneuse. --}}
                        <div
                            wire:key="apercu-courrier-agrandi-{{ $courrier->id }}"
                            wire:ignore
                            x-data="{
                                erreur: null,
                                zoom: 100,
                                url: @js(route('apercus.manifeste', ['courrier', $courrier->id])),
                                pageActuelle: 1,
                                numPages: 1,
                                instance() {
                                    const apercu = window.DocumentPreview.obtenir(this.url + ':agrandi');
                                    apercu.boite = document.getElementById('apercu-courrier-agrandi-corps');
                                    apercu.conteneur = document.getElementById('apercu-courrier-agrandi-conteneur');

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
                                        console.error('[aperçu courrier agrandi]', e);
                                        this.erreur = e.message ?? String(e);
                                    }
                                },
                                async zoomer(nouveauZoom) {
                                    this.zoom = nouveauZoom;

                                    try {
                                        await this.instance().zoomer(this.zoom);
                                    } catch (e) {
                                        console.error('[aperçu courrier agrandi] zoom', e);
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
                                        console.error('[aperçu courrier agrandi] page suivante', e);
                                        this.erreur = e.message ?? String(e);
                                    }
                                },
                                async pagePrecedente() {
                                    try {
                                        const apercu = this.instance();
                                        await apercu.pagePrecedente();
                                        this.pageActuelle = apercu.pageActuelle;
                                    } catch (e) {
                                        console.error('[aperçu courrier agrandi] page précédente', e);
                                        this.erreur = e.message ?? String(e);
                                    }
                                },
                            }"
                            x-on:modal-show.document="if ($event.detail.name === 'apercu-courrier-agrandi') { rendre(); }"
                        >
                            {{-- Impose la hauteur sur la fenêtre elle-même, car la variante sans cadre n'en garantit aucune. --}}
                            {{-- Évite de forcer l'affichage, qui laisserait la fenêtre fermée réserver sa hauteur. --}}
                            <flux:modal name="apercu-courrier-agrandi" variant="bare" class="h-[88vh]! max-h-[88vh]! w-full! max-w-7xl! overflow-hidden! rounded-xl! bg-white! p-0! shadow-lg! dark:bg-zinc-900!">
                                <div class="flex h-full min-h-0 flex-col">
                                    <x-apercu.barre-outils
                                        variant="modale"
                                        :nom-fichier="basename($courrier->fichier_path)"
                                        :numero-reference="$courrier->numero_reference"
                                        fermer-modale="apercu-courrier-agrandi"
                                    />

                                    {{-- Affiche le document et sa correspondance en deux colonnes dès 900 pixels. --}}
                                    <div class="flex min-h-0 flex-1 flex-col min-[900px]:flex-row">
                                        <x-apercu.visionneuse id="apercu-courrier-agrandi" grandir />
                                        <div class="h-64 shrink-0 min-[900px]:h-auto min-[900px]:w-90">
                                            <x-apercu.panneau-correspondance
                                                :objet="$courrier->objet"
                                                :numero-reference="$courrier->numero_reference"
                                                :expediteur-nom="$courrier->expediteur_nom"
                                                :expediteur-organisation="$courrier->expediteur_organisation"
                                                :expediteur-fonction="$courrier->expediteur_fonction"
                                                :expediteur-adresse="$courrier->expediteur_adresse"
                                                :expediteur-telephone="$courrier->expediteur_telephone"
                                                :expediteur-email="$courrier->expediteur_email"
                                                :destinataire="$courrier->destinataire"
                                                :date="$courrier->date_mouvement"
                                                :nom-fichier="basename($courrier->fichier_path)"
                                            />
                                        </div>
                                    </div>
                                </div>
                            </flux:modal>
                        </div>
                    @else
                        <div class="flex h-40 flex-col items-center justify-center gap-2 rounded-lg border border-dashed border-brand-border bg-white text-center">
                            <flux:icon.document class="size-8 text-brand-text-muted" />
                            <span class="text-sm text-brand-text-secondary">{{ __('Aucun document numérisé pour ce courrier.') }}</span>
                        </div>
                    @endif
                </div>
            </div>

            {{-- Résume les fichiers joints, avec un lien « Voir tous » qui ouvre l'onglet. --}}
            @if ($courrier->piecesJointes->isNotEmpty() && $this->droits['voirPiecesJointes'])
                <div class="rounded-2xl border border-brand-border bg-white p-4 shadow-sm dark:border-zinc-700 dark:bg-zinc-900">
                    <div class="mb-3 flex items-center justify-between gap-2">
                        <div class="flex items-center gap-2">
                            <flux:icon.paper-clip class="size-4 text-brand-accent" />
                            <flux:heading level="3">{{ __('Fichiers joints') }} ({{ $courrier->piecesJointes->count() }})</flux:heading>
                        </div>
                        <button type="button" x-on:click="onglet = 'pieces-jointes'" class="text-sm text-brand-accent hover:underline">
                            {{ __('Voir tous') }} →
                        </button>
                    </div>
                    <ul class="space-y-2 text-sm">
                        @foreach ($courrier->piecesJointes->take(3) as $pieceJointe)
                            <li class="flex items-center justify-between gap-2">
                                @if ($this->peutVoirContenu)
                                    <x-apercu.piece-jointe :piece-jointe="$pieceJointe" suffixe="carte" :reference="$courrier->numero_reference" />
                                @else
                                    <span class="truncate">{{ $pieceJointe->nom_original }}</span>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif

            {{-- Propose les actions rapides, qui pointent vers de vraies actions de la page (pas en accès limité). --}}
            @unless ($this->accesRestreint)
            <div class="rounded-2xl border border-brand-border bg-white p-4 shadow-sm dark:border-zinc-700 dark:bg-zinc-900">
                <div class="mb-3 flex items-center gap-2">
                    <flux:icon.bolt class="size-4 text-brand-accent" />
                    <flux:heading level="3">{{ __('Actions rapides') }}</flux:heading>
                </div>
                <div class="grid grid-cols-2 gap-2">
                    @if ($this->droits['repondre'])
                        <flux:tooltip content="{{ __('Bientôt disponible') }}">
                            <flux:button size="sm" variant="outline" icon="arrow-uturn-left" disabled class="w-full">{{ __('Répondre') }}</flux:button>
                        </flux:tooltip>
                    @endif
                    @if ($courrier->statut === 'en_attente_de_transfert' && $this->peutTransferer)
                        <flux:button size="sm" variant="outline" icon="arrow-right-circle" class="w-full" x-on:click="$dispatch('modal-show', { name: 'transferer-modal' })">
                            {{ __('Transférer') }}
                        </flux:button>
                    @else
                        <flux:tooltip content="{{ __('Non applicable au statut actuel') }}">
                            <flux:button size="sm" variant="outline" icon="arrow-right-circle" disabled class="w-full">{{ __('Transférer') }}</flux:button>
                        </flux:tooltip>
                    @endif
                    @if ($this->droits['creerNote'])
                        <flux:tooltip content="{{ __('Bientôt disponible') }}">
                            <flux:button size="sm" variant="outline" icon="document-plus" disabled class="w-full">{{ __('Créer une note') }}</flux:button>
                        </flux:tooltip>
                    @endif
                    @can('imprimerBordereau', $courrier)
                        <flux:button size="sm" variant="outline" icon="printer" :href="route('courriers.bordereau', $courrier->id)" target="_blank" class="w-full">
                            {{ __('Imprimer') }}
                        </flux:button>
                    @else
                        <flux:button size="sm" variant="outline" icon="printer" disabled class="w-full">{{ __('Imprimer') }}</flux:button>
                    @endcan
                </div>

                {{-- Permet de classer dans un dossier sans dépendre du statut, même pour un courrier archivé. --}}
                @if ($this->peutClasser)
                    <div class="mt-3 border-t border-brand-border pt-3 dark:border-zinc-700">
                        <div class="flex items-center justify-between gap-2">
                            <div class="min-w-0">
                                <flux:text class="text-xs text-zinc-500">{{ __('Dossier de classement') }}</flux:text>
                                <div class="truncate text-sm font-medium">
                                    {{ $courrier->dossierClassement?->nom ?? __('Non classé') }}
                                </div>
                            </div>
                            <flux:button size="sm" variant="outline" icon="folder" wire:click="ouvrirClassement">
                                {{ $courrier->dossier_classement_id ? __('Changer') : __('Classer') }}
                            </flux:button>
                        </div>
                    </div>
                @endif

                {{-- Permet d'émettre une décharge seulement sur un courrier archivé, une à la fois. --}}
                @if ($this->peutEmettreDecharge)
                    <div class="mt-3 border-t border-brand-border pt-3 dark:border-zinc-700">
                        @if ($courrier->dechargeActive)
                            <div class="flex items-center justify-between gap-2">
                                <div class="min-w-0">
                                    <flux:text class="text-xs text-zinc-500">{{ __('Original emprunté') }}</flux:text>
                                    <div class="truncate text-sm font-medium">
                                        {{ $courrier->dechargeActive->numero_reference }} - {{ $courrier->dechargeActive->emprunteur->name }}
                                    </div>
                                    <flux:text class="text-xs text-zinc-400">{{ $courrier->dechargeActive->emprunte_le->format('d/m/Y H:i') }}</flux:text>
                                </div>
                                <flux:button size="sm" variant="outline" icon="arrow-uturn-left" wire:click="marquerDechargeRendue">
                                    {{ __('Marquer rendu') }}
                                </flux:button>
                            </div>
                        @else
                            <div class="flex items-center justify-between gap-2">
                                <flux:text class="text-xs text-zinc-500">{{ __('Original physique') }}</flux:text>
                                <flux:button size="sm" variant="outline" icon="arrow-up-tray" wire:click="ouvrirDecharge">
                                    {{ __('Emprunter l\'original') }}
                                </flux:button>
                            </div>
                        @endif
                    </div>
                @endif
            </div>
            @endunless

            {{-- Place ici la fenêtre de classement, près de son déclencheur, réservée à qui a le droit de classer. --}}
            @if ($this->peutClasser)
                <flux:modal name="classement-dossier-modal" class="w-full max-w-sm">
                    <div class="space-y-4">
                        <flux:heading size="lg">{{ __('Classer dans un dossier') }}</flux:heading>

                        @if ($this->dossiersAccessibles->isEmpty())
                            <flux:text class="text-zinc-500">{{ __('Aucun dossier de classement accessible. Créez-en un depuis "Dossiers & Archives".') }}</flux:text>
                        @else
                            {{-- Corrige le sélecteur de dossier, qui affichait deux fois « Choisissez un dossier ». --}}
                            <flux:select wire:model="dossierAClasserId" :label="__('Dossier')">
                                <flux:select.option value="">{{ __('Choisir un dossier') }}</flux:select.option>
                                @foreach ($this->dossiersAccessibles as $dossier)
                                    <flux:select.option value="{{ $dossier->id }}">{{ $dossier->nom }}</flux:select.option>
                                @endforeach
                            </flux:select>
                        @endif

                        <div class="flex items-center justify-between gap-2 border-t border-brand-border pt-4 dark:border-zinc-700">
                            @if ($courrier->dossier_classement_id)
                                <flux:button variant="ghost" icon="folder-minus" wire:click="retirerDuDossier">{{ __('Retirer du dossier') }}</flux:button>
                            @else
                                <span></span>
                            @endif
                            <div class="flex gap-2">
                                <flux:modal.close><flux:button variant="ghost">{{ __('Annuler') }}</flux:button></flux:modal.close>
                                <flux:button variant="primary" icon="check" wire:click="classerDansDossier" :disabled="$this->dossiersAccessibles->isEmpty()">{{ __('Classer') }}</flux:button>
                            </div>
                        </div>
                    </div>
                </flux:modal>
            @endif

            {{-- Place ici la fenêtre d'émission d'une décharge, réservée à qui en a le droit et vérifiée côté serveur. --}}
            @if ($this->peutEmettreDecharge)
                <flux:modal name="decharge-modal" class="w-full max-w-sm">
                    <div class="space-y-4">
                        <flux:heading size="lg">{{ __('Emprunter l\'original') }}</flux:heading>
                        <flux:text class="text-zinc-500">
                            {{ __('Une décharge sera générée avec un numéro de reçu unique, tracée dans l\'historique du courrier.') }}
                        </flux:text>

                        {{-- Applique les mêmes correctifs que la fenêtre de classement. --}}
                        <flux:select wire:model="dechargeEmprunteurId" :label="__('Emprunteur')" label:class="champ-obligatoire">
                            <flux:select.option value="">{{ __('Choisir un utilisateur') }}</flux:select.option>
                            @foreach ($this->utilisateursPourDecharge as $utilisateur)
                                <flux:select.option value="{{ $utilisateur->id }}">{{ $utilisateur->name }}</flux:select.option>
                            @endforeach
                        </flux:select>

                        <flux:textarea wire:model="dechargeMotif" :label="__('Motif (optionnel)')" rows="2" />

                        @if ($courrier->dossierClassement?->reference_localisation_physique)
                            <flux:text class="text-xs text-zinc-400">
                                {{ __('Rangement : :lieu', ['lieu' => $courrier->dossierClassement->reference_localisation_physique]) }}
                            </flux:text>
                        @endif

                        <div class="flex justify-end gap-2 border-t border-brand-border pt-4 dark:border-zinc-700">
                            <flux:modal.close><flux:button variant="ghost">{{ __('Annuler') }}</flux:button></flux:modal.close>
                            <flux:button variant="primary" icon="check" wire:click="emettreDecharge">{{ __('Émettre la décharge') }}</flux:button>
                        </div>
                    </div>
                </flux:modal>
            @endif

            @if ($courrier->expediteur_nom || $courrier->expediteur_organisation || $courrier->expediteur_telephone || $courrier->expediteur_email)
                <div class="rounded-2xl border border-brand-border bg-white p-4 shadow-sm dark:border-zinc-700 dark:bg-zinc-900">
                    <div class="mb-3 flex items-center gap-2">
                        <flux:icon.user class="size-4 text-brand-accent" />
                        <flux:heading level="3">{{ __('Informations sur l\'expéditeur') }}</flux:heading>
                    </div>
                    <dl class="space-y-2 text-sm">
                        <div class="flex justify-between gap-2"><dt class="text-zinc-500">{{ __('Nom') }}</dt><dd class="font-medium">{{ $courrier->expediteur_nom ?: '-' }}</dd></div>
                        <div class="flex justify-between gap-2"><dt class="text-zinc-500">{{ __('Organisation') }}</dt><dd class="font-medium">{{ $courrier->expediteur_organisation ?: '-' }}</dd></div>
                        <div class="flex justify-between gap-2"><dt class="text-zinc-500">{{ __('Email') }}</dt><dd class="font-medium">{{ $courrier->expediteur_email ?: '-' }}</dd></div>
                        <div class="flex justify-between gap-2"><dt class="text-zinc-500">{{ __('Téléphone') }}</dt><dd class="font-medium">{{ $courrier->expediteur_telephone ?: '-' }}</dd></div>
                        <div class="flex justify-between gap-2"><dt class="text-zinc-500">{{ __('Adresse') }}</dt><dd class="text-end font-medium">{{ $courrier->expediteur_adresse ?: '-' }}</dd></div>
                    </dl>
                </div>
            @endif

            @if ($courrier->destinataire)
                <div class="rounded-2xl border border-brand-border bg-white p-4 shadow-sm dark:border-zinc-700 dark:bg-zinc-900">
                    <div class="mb-3 flex items-center gap-2">
                        <flux:icon.users class="size-4 text-brand-accent" />
                        <flux:heading level="3">{{ __('Informations sur le destinataire') }}</flux:heading>
                    </div>
                    <flux:text>{{ $courrier->destinataire }}</flux:text>
                </div>
            @endif
        </div>
    </div>
</section>
