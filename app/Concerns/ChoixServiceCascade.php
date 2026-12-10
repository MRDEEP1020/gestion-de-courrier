<?php

namespace App\Concerns;

use App\Models\OrganizationUnit;
use App\Models\Service;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;

// Choisit le service destinataire d'un transfert par une cascade site, direction, département, service, partagée par les trois points d'entrée du transfert.
trait ChoixServiceCascade
{
    public ?int $siteSelectionneId = null;

    // Niveau Direction facultatif, comme le site.
    public ?int $directionSelectionneeId = null;

    public ?int $departementSelectionneId = null;

    public ?int $uniteSelectionneeId = null;

    // Déduit le site de la personne qui transfère d'après son entité, ou le seul site actif.
    #[Computed]
    public function siteAutomatique(): ?OrganizationUnit
    {
        $noeud = Auth::user()?->entitePrincipale();

        for ($profondeur = 0; $noeud !== null && $profondeur < 10; $profondeur++) {
            if ($noeud->type === OrganizationUnit::TYPE_SITE) {
                return $noeud;
            }

            $noeud = $noeud->parent_id ? OrganizationUnit::find($noeud->parent_id) : null;
        }

        return $this->sitesDisponibles->count() === 1 ? $this->sitesDisponibles->first() : null;
    }

    // Impose le site de la personne à chaque requête, même si la requête est modifiée dans le navigateur.
    public function bootedChoixServiceCascade(): void
    {
        $this->appliquerSiteAutomatique();
    }

    protected function appliquerSiteAutomatique(): void
    {
        if (($site = $this->siteAutomatique) && $this->siteSelectionneId !== $site->id) {
            $this->siteSelectionneId = $site->id;
            $this->reset('directionSelectionneeId', 'departementSelectionneId', 'uniteSelectionneeId');
        }
    }

    // Vide les niveaux dépendants quand un niveau change.
    public function updatedSiteSelectionneId(): void
    {
        $this->reset('directionSelectionneeId', 'departementSelectionneId', 'uniteSelectionneeId');
    }

    public function updatedDirectionSelectionneeId(): void
    {
        $this->reset('departementSelectionneId', 'uniteSelectionneeId');
    }

    public function updatedDepartementSelectionneId(): void
    {
        $this->reset('uniteSelectionneeId');
    }

    #[Computed]
    public function sitesDisponibles()
    {
        return OrganizationUnit::query()
            ->where('type', OrganizationUnit::TYPE_SITE)
            ->where('status', OrganizationUnit::STATUT_ACTIF)
            ->orderBy('name')
            ->get();
    }

    #[Computed]
    public function directionsDisponibles()
    {
        return OrganizationUnit::enfantsActifsDe($this->siteSelectionneId, OrganizationUnit::TYPE_DIRECTION);
    }

    // Rend le site et la direction facultatifs, et inclut les services rattachés directement.
    #[Computed]
    public function departementsDisponibles()
    {
        return OrganizationUnit::niveauDepartementSous($this->directionSelectionneeId ?? $this->siteSelectionneId);
    }

    // Inclut les sous-services, qui peuvent être la destination finale.
    #[Computed]
    public function unitesDisponibles()
    {
        return OrganizationUnit::unitesSous($this->departementSelectionneId);
    }

    // Donne le nom de la direction ou du site choisi, pour le libellé de l'option vide.
    #[Computed]
    public function nomParentCascade(): ?string
    {
        $parentId = $this->directionSelectionneeId ?? $this->siteSelectionneId;

        return $parentId ? OrganizationUnit::whereKey($parentId)->value('name') : null;
    }

    // Rappelle sous la cascade l'entité qui recevra le courrier et son chef.
    #[Computed]
    public function destinataireCascade(): ?OrganizationUnit
    {
        $noeudId = $this->uniteSelectionneeId ?: $this->departementSelectionneId ?: $this->directionSelectionneeId ?: $this->siteSelectionneId;

        return $noeudId ? OrganizationUnit::with('service.responsable')->find($noeudId) : null;
    }

    // Préremplit la cascade depuis un service réel, ou la laisse vide si aucun nœud n'y est relié.
    protected function preselectionnerCascadeDepuisService(?int $serviceId): void
    {
        if ($serviceId === null) {
            return;
        }

        $selection = OrganizationUnit::selectionCascade(OrganizationUnit::where('service_id', $serviceId)->first());

        // Ignore une proposition hors du site de la personne.
        if (($site = $this->siteAutomatique) && $selection['site'] !== $site->id) {
            return;
        }

        $this->siteSelectionneId = $selection['site'];
        $this->directionSelectionneeId = $selection['direction'];
        $this->departementSelectionneId = $selection['departement'];
        $this->uniteSelectionneeId = $selection['unite'];
    }

    // Donne le service réel retenu par la cascade, qui doit être actif et avoir un chef.
    protected function serviceChoisiOuEchec(): ?Service
    {
        // Efface l'erreur d'une tentative précédente.
        $this->resetErrorBag('uniteSelectionneeId');
        $this->appliquerSiteAutomatique();

        $niveaux = array_filter([
            'siteSelectionneId' => $this->siteSelectionneId,
            'directionSelectionneeId' => $this->directionSelectionneeId,
            'departementSelectionneId' => $this->departementSelectionneId,
            'uniteSelectionneeId' => $this->uniteSelectionneeId,
        ]);

        // Refuse un site seul qui ne reçoit pas de courriers, avec le même message que si rien n'était choisi.
        $siteAutoSeul = array_keys($niveaux) === ['siteSelectionneId']
            && $this->siteAutomatique?->service_id === null;

        if ($niveaux === [] || $siteAutoSeul) {
            $this->addError('uniteSelectionneeId', __('Choisissez une direction, un département ou un service.'));

            return null;
        }

        $proprieteRetenue = array_key_last($niveaux);
        $unite = OrganizationUnit::find(array_pop($niveaux));

        // Ignore une unité restée en mémoire qui ne correspond plus au niveau affiché au-dessus.
        $parentAttendu = $niveaux === [] ? null : end($niveaux);

        if ($unite && $unite->parent_id !== $parentAttendu) {
            $this->reset($proprieteRetenue);
            $this->addError('uniteSelectionneeId', __('La sélection a changé, vérifiez le département et le service, puis confirmez à nouveau.'));

            return null;
        }

        $service = $unite?->service_id ? Service::find($unite->service_id) : null;

        if ($service === null || ! $service->actif) {
            $this->addError('uniteSelectionneeId', __('Choisissez une entité déjà reliée à un service réel (configurez le lien depuis Organisation si besoin).'));

            return null;
        }

        // Sans chef, l'entité reçoit quand même si un de ses membres peut accepter et signer.
        if (! $service->peutRecevoirUnTransfert()) {
            $this->addError('uniteSelectionneeId', __('« :nom » n\'a pas de :titre désigné ni de membre autorisé à accepter : personne ne pourrait accepter ce courrier.', [
                'nom' => $unite->name,
                'titre' => mb_strtolower($unite->titreDuChef()),
            ]));

            return null;
        }

        return $service;
    }

    protected function reinitialiserCascade(): void
    {
        $this->reset('siteSelectionneId', 'directionSelectionneeId', 'departementSelectionneId', 'uniteSelectionneeId');
        unset($this->sitesDisponibles, $this->directionsDisponibles, $this->departementsDisponibles, $this->unitesDisponibles, $this->destinataireCascade, $this->nomParentCascade);
        $this->appliquerSiteAutomatique();
    }
}
