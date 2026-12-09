{{-- Affiche dans l'en-tête de la fiche les actions du circuit de traitement. --}}
{{-- Accès limité (lien d'e-mail sans connexion) : seulement accepter / refuser, remise et signature de l'original, --}}
{{-- transmission et affectation (voir App\Services\AccesRestreint::ACTIONS, contrôlé aussi côté serveur). --}}
@php
    $restreint = $this->accesRestreint;
    $dechargeEnAttente = $courrier->statut === 'enregistre' && ! $courrier->dechargeTerminee();
    $transfertCircuit = $courrier->dernierTransfert;
    $actionDelai = $courrier->statut !== 'enregistre' && $this->peutFixerDelai;
    $actionReaffecter = $this->droits['reaffecter'] && $courrier->affectationCourante && in_array($courrier->statut, ['affecte', 'en_traitement', 'en_validation', 'en_attente_information']);
    $actionAttente = $this->droits['mettreEnAttente'] && in_array($courrier->statut, ['affecte', 'en_traitement', 'en_validation'], true);
    $actionRejeter = $this->droits['rejeter'] && ! in_array($courrier->statut, ['traite', 'archive', 'rejete'], true);
    // Affiche un bouton direct pour une seule action secondaire, un menu pour deux ou plus.
    $actionsSecondaires = $dechargeEnAttente ? [] : array_values(array_filter([
        $actionDelai ? ['modale' => 'delai-modal', 'icone' => 'clock', 'libelle' => __('Modifier le délai'), 'danger' => false] : null,
        $actionReaffecter ? ['modale' => 'reaffecter-modal', 'icone' => 'arrow-path', 'libelle' => __('Réaffecter'), 'danger' => false] : null,
        $actionAttente ? ['modale' => 'attente-modal', 'icone' => 'pause-circle', 'libelle' => __('Mettre en attente'), 'danger' => false] : null,
        $actionRejeter ? ['modale' => 'rejeter-modal', 'icone' => 'no-symbol', 'libelle' => __('Rejeter'), 'danger' => true] : null,
    ]));
@endphp

{{-- Permet à l'accueil de transférer au service. --}}
@if (! $restreint && $courrier->statut === 'en_attente_de_transfert' && $this->peutTransferer)
    <flux:modal.trigger name="transferer-modal">
        <flux:button variant="primary" icon="arrow-right-circle">{{ __('Transférer au service') }}</flux:button>
    </flux:modal.trigger>
@endif

{{-- Permet à la personne affectée d'un service de suivi d'envoyer au service concerné. --}}
@if (! $restreint && $this->peutOrienter)
    <flux:modal.trigger name="orienter-modal">
        <flux:button variant="primary" icon="arrow-right-circle">{{ __('Envoyer au service concerné') }}</flux:button>
    </flux:modal.trigger>
@endif

{{-- Permet au responsable du service destinataire d'accepter ou de refuser. --}}
@if ($courrier->statut === 'en_cours_de_transfert' && $this->peutDeciderTransfert)
    <flux:modal.trigger name="accepter-transfert-modal">
        <flux:button variant="primary" icon="check">{{ __('Accepter le courrier') }}</flux:button>
    </flux:modal.trigger>
    <flux:modal.trigger name="refuser-transfert-modal">
        <flux:button variant="outline" icon="x-mark">{{ __('Refuser') }}</flux:button>
    </flux:modal.trigger>
@endif

{{-- Gère la décharge : signature par la personne de l'entité qui reçoit l'original (ou, pour une ancienne décharge, remise confirmée par l'accueil). --}}
@if ($transfertCircuit?->estAccepte() && $this->peutMarquerOriginalRemis)
    <flux:modal.trigger name="remise-original-modal">
        <flux:button variant="primary" icon="document-check">{{ __('Marquer l\'original comme remis') }}</flux:button>
    </flux:modal.trigger>
@endif
@if ($transfertCircuit?->estAccepte() && $this->peutSignerReception)
    <flux:modal.trigger name="signer-reception-modal">
        <flux:button variant="primary" icon="pencil-square">{{ __('Signer la décharge') }}</flux:button>
    </flux:modal.trigger>
@endif

{{-- Permet de remettre un pli confidentiel à son destinataire. --}}
@if (! $restreint && $this->peutCloturerConfidentiel)
    <flux:modal.trigger name="confidentiel-remis-modal">
        <flux:button variant="primary" icon="lock-closed">{{ __('Marquer comme remis') }}</flux:button>
    </flux:modal.trigger>
@endif

{{-- Permet de transmettre à une unité placée sous l'entité. --}}
@if ($this->peutTransmettre && $this->unitesSubordonnees->isNotEmpty())
    <flux:modal.trigger name="transmettre-modal">
        <flux:button variant="primary" icon="arrow-down-right">{{ __('Transmettre à une unité') }}</flux:button>
    </flux:modal.trigger>
@endif

{{-- Permet la première affectation, une fois la décharge remise et signée. --}}
@if ($this->peutAffecterPremiere)
    <flux:modal.trigger name="affecter-modal">
        <flux:button variant="primary" icon="user-plus">{{ __('Affecter') }}</flux:button>
    </flux:modal.trigger>
@endif

{{-- La suite du circuit (traitement, validation, signature DG, trésorerie, relances…) demande de se connecter. --}}
@unless ($restreint)
{{-- Permet au collaborateur affecté de démarrer et de soumettre. --}}
@if ($this->peutTraiter && $courrier->statut === 'affecte')
    <flux:modal.trigger name="demarrer-modal">
        <flux:button variant="primary" icon="play">{{ __('Démarrer le traitement') }}</flux:button>
    </flux:modal.trigger>
@elseif ($this->peutTraiter && $courrier->statut === 'en_traitement' && ($this->droits['validerDirectement'] || $this->droits['soumettreValidation']))
    @if ($this->droits['validerDirectement'])
        <flux:modal.trigger name="valider-directement-modal">
            <flux:button variant="primary" icon="check-badge">{{ __('Valider directement') }}</flux:button>
        </flux:modal.trigger>
    @endif
    {{-- Masque l'action pour le chef qui traite lui-même. --}}
    @if ($this->droits['soumettreValidation'])
        <flux:modal.trigger name="soumettre-modal">
            <flux:button :variant="$this->droits['validerDirectement'] ? 'outline' : 'primary'" icon="paper-airplane">{{ __('Soumettre pour validation') }}</flux:button>
        </flux:modal.trigger>
    @endif
@endif

{{-- Permet au responsable de valider, d'envoyer en signature DG ou de renvoyer. --}}
@if ($courrier->statut === 'en_validation' && $this->peutValider)
    <flux:modal.trigger name="valider-modal">
        <flux:button variant="primary" icon="check-badge">{{ __('Valider') }}</flux:button>
    </flux:modal.trigger>
    @if ($this->peutEnvoyerSignatureDg)
        <flux:modal.trigger name="signature-dg-modal">
            <flux:button variant="outline" icon="paper-airplane">{{ __('Envoyer en signature DG') }}</flux:button>
        </flux:modal.trigger>
    @endif
    @if ($this->droits['renvoyerCorrection'])
        <flux:modal.trigger name="renvoyer-modal">
            <flux:button variant="outline" icon="arrow-uturn-left">{{ __('Renvoyer pour correction') }}</flux:button>
        </flux:modal.trigger>
    @endif
@endif

{{-- Permet à la DG de signer et clôturer, ou de signer et transmettre à la trésorerie. --}}
@if ($courrier->statut === 'en_attente_signature_dg' && $this->peutSignerDg)
    <flux:modal.trigger name="signer-cloturer-modal">
        <flux:button variant="primary" icon="identification">{{ __('Signer et clôturer') }}</flux:button>
    </flux:modal.trigger>
    <flux:modal.trigger name="signer-tresorerie-modal">
        <flux:button variant="outline" icon="banknotes">{{ __('Signer et transmettre à la trésorerie') }}</flux:button>
    </flux:modal.trigger>
@endif

{{-- Permet à la trésorerie de clôturer après le décaissement. --}}
@if ($courrier->statut === 'en_attente_tresorerie' && $this->peutTraiterTresorerie)
    <flux:modal.trigger name="tresorerie-modal">
        <flux:button variant="primary" icon="banknotes">{{ __('Marquer comme traité') }}</flux:button>
    </flux:modal.trigger>
@endif

{{-- Permet de reprendre après une mise en attente. --}}
@if ($this->droits['reprendre'] && $courrier->statut === 'en_attente_information')
    <flux:modal.trigger name="reprendre-modal">
        <flux:button variant="primary" icon="play">{{ __('Reprendre le traitement') }}</flux:button>
    </flux:modal.trigger>
@endif

{{-- Rend visible le bouton de relance, que le chef peut utiliser sur un courrier affecté à un autre. --}}
@if ($this->droits['relancer'])
    <flux:modal.trigger name="relancer-modal">
        <flux:button variant="outline" icon="bell-alert">{{ __('Relancer') }}</flux:button>
    </flux:modal.trigger>
@endif

{{-- Regroupe les actions secondaires. --}}
@if (count($actionsSecondaires) === 1)
    @php $seule = $actionsSecondaires[0]; @endphp
    <flux:modal.trigger :name="$seule['modale']">
        <flux:button :variant="$seule['danger'] ? 'danger' : 'outline'" :icon="$seule['icone']">{{ $seule['libelle'] }}</flux:button>
    </flux:modal.trigger>
@elseif (count($actionsSecondaires) > 1)
    <flux:dropdown position="bottom" align="end">
        <flux:button variant="outline" icon="ellipsis-horizontal" icon:trailing="chevron-down">{{ __('Autres actions') }}</flux:button>
        <flux:menu>
            @foreach ($actionsSecondaires as $action)
                @if ($action['danger'])
                    @if (! $loop->first)
                        <flux:menu.separator />
                    @endif
                    <flux:menu.item :icon="$action['icone']" variant="danger" x-on:click="$flux.modal('{{ $action['modale'] }}').show()">{{ $action['libelle'] }}</flux:menu.item>
                @else
                    <flux:menu.item :icon="$action['icone']" x-on:click="$flux.modal('{{ $action['modale'] }}').show()">{{ $action['libelle'] }}</flux:menu.item>
                @endif
            @endforeach
        </flux:menu>
    </flux:dropdown>
@endif
@endunless
