{{-- Choisit le service destinataire d'un transfert par une cascade site, direction, département, service. --}}
<div class="space-y-3">
    {{-- Déduit le site de la place de la personne, l'applique côté serveur et ne l'affiche plus. --}}
    @unless ($this->siteAutomatique)
        <flux:select wire:model.live="siteSelectionneId" :label="__('Site')" placeholder="{{ __('Aucun (racine)') }}">
            <flux:select.option value="">{{ __('Aucun (racine)') }}</flux:select.option>
            @foreach ($this->sitesDisponibles as $site)
                <flux:select.option value="{{ $site->id }}">{{ $site->name }}</flux:select.option>
            @endforeach
        </flux:select>
    @endunless

    @if ($this->directionsDisponibles->isNotEmpty())
        <div wire:key="cascade-direction-{{ $siteSelectionneId ?? 'racine' }}">
            <flux:select wire:model.live="directionSelectionneeId" :label="__('Direction')" placeholder="{{ __('Aucune (direct)') }}">
                <flux:select.option value="">{{ __('Aucune (direct)') }}</flux:select.option>
                @foreach ($this->directionsDisponibles as $direction)
                    <flux:select.option value="{{ $direction->id }}">{{ $direction->name }}</flux:select.option>
                @endforeach
            </flux:select>
        </div>
    @endif

    @if ($this->departementsDisponibles->isNotEmpty())
        <div wire:key="cascade-departement-{{ $directionSelectionneeId ?? $siteSelectionneId ?? 'racine' }}">
            {{-- Rend ce niveau facultatif, une direction ou le site pouvant recevoir le courrier. --}}
            <flux:select wire:model.live="departementSelectionneId" :label="__('Département / Service')">
                <flux:select.option value="">{{ $this->nomParentCascade ? __('Aucun (:entite reçoit directement)', ['entite' => $this->nomParentCascade]) : __('Choisir un département ou un service') }}</flux:select.option>
                @foreach ($this->departementsDisponibles as $departement)
                    <flux:select.option value="{{ $departement->id }}">{{ $departement->name }}</flux:select.option>
                @endforeach
            </flux:select>
        </div>
    @endif

    @if ($departementSelectionneId && $this->unitesDisponibles->isNotEmpty())
        <div wire:key="cascade-unite-{{ $departementSelectionneId }}">
            <flux:select wire:model.live="uniteSelectionneeId" :label="__('Service / Unité')">
                <flux:select.option value="">{{ __('Aucun (:entite reçoit directement)', ['entite' => $this->departementsDisponibles->firstWhere('id', $departementSelectionneId)?->name]) }}</flux:select.option>
                @foreach ($this->unitesDisponibles as $unite)
                    <flux:select.option value="{{ $unite->id }}">{{ $unite->name }}</flux:select.option>
                @endforeach
            </flux:select>
        </div>
    @endif

    {{-- Rappelle l'entité qui recevra le courrier et son chef. --}}
    @if ($destinataire = $this->destinataireCascade)
        <div class="rounded-lg bg-brand-accent-soft px-3 py-2 text-sm dark:bg-zinc-800">
            {{ __('Destinataire') }} : <strong>{{ $destinataire->name }}</strong>
            - {{ $destinataire->titreDuChef() }} : {{ $destinataire->service?->responsable?->name ?? __('aucun') }}
            {{-- Sans chef, les membres autorisés à accepter et signer sont prévenus à sa place. --}}
            @if ($destinataire->service && $destinataire->service->responsable_id === null && $destinataire->service->signataires()->isNotEmpty())
                <div class="mt-1 text-xs text-zinc-500">{{ __('Sans chef, les membres de l\'entité autorisés à accepter et signer seront prévenus.') }}</div>
            @endif
        </div>
    @endif

    {{-- N'affiche ce message que si le sélecteur n'affiche pas déjà l'erreur. --}}
    @unless ($departementSelectionneId && $this->unitesDisponibles->isNotEmpty())
        @error('uniteSelectionneeId') <flux:text class="text-sm text-brand-danger">{{ $message }}</flux:text> @enderror
    @endunless
</div>
