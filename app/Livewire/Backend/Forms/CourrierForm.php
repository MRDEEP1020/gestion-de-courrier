<?php

namespace App\Livewire\Backend\Forms;

use App\Models\ListeReference;
use App\Models\User;
use App\Services\ClassificationService;
use Illuminate\Validation\Rule;
use Livewire\Form;

class CourrierForm extends Form
{
    // Regroupe les champs du formulaire d'enregistrement d'un courrier.

    // Types de document proposés dans la liste, gérables depuis les paramètres, sans contrainte de validation pour garder les valeurs historiques.
    public static function typesDocument(): array
    {
        return ListeReference::valeursActives(ListeReference::TYPE_DOCUMENT);
    }

    public string $sens = 'entrant';

    public string $date_mouvement = '';

    public ?string $expediteur_nom = null;

    public ?string $expediteur_organisation = null;

    // Coordonnées de contact de l'expéditeur, séparées par type.
    public ?string $expediteur_telephone = null;

    public ?string $expediteur_email = null;

    public ?string $expediteur_adresse = null;

    // Identifiants légaux de l'expéditeur, distincts de ses coordonnées.
    public ?string $expediteur_rc = null;

    public ?string $expediteur_niu = null;

    public ?string $destinataire = null;

    public string $objet = '';

    public string $type_document = '';

    // Sous-type de sinistre, matériel ou corporel, utile seulement pour un sinistre.
    public ?string $sous_type_sinistre = null;

    public string $mode_reception = 'depot_physique';

    public ?int $service_id = null;

    public string $priorite = 'normale';

    // Niveau de confidentialité de 1 à 5.
    public int $confidentialite = 1;

    public function rules(): array
    {
        return [
            'sens' => ['required', Rule::in(['entrant', 'sortant'])],
            'date_mouvement' => ['required', 'date'],
            'expediteur_nom' => ['nullable', 'string', 'max:255'],
            'expediteur_organisation' => ['nullable', 'string', 'max:255'],
            'expediteur_telephone' => ['nullable', 'string', 'max:255'],
            'expediteur_email' => ['nullable', 'email', 'max:255'],
            'expediteur_adresse' => ['nullable', 'string', 'max:255'],
            'expediteur_rc' => ['nullable', 'string', 'max:255'],
            'expediteur_niu' => ['nullable', 'string', 'max:255'],
            'destinataire' => ['nullable', 'string'],
            'objet' => ['required', 'string', 'max:255'],
            'type_document' => ['required', 'string', 'max:255'],
            // Exige le sous-type seulement pour un sinistre, avec deux jeux de règles car Laravel ignore les règles implicites quand le champ est facultatif.
            'sous_type_sinistre' => $this->estUnSinistre()
                ? ['required', Rule::in(['materiel', 'corporel'])]
                : ['nullable', Rule::in(['materiel', 'corporel'])],
            'mode_reception' => ['required', Rule::in(ListeReference::valeursActives(ListeReference::MODE_RECEPTION))],
            // Ne demande plus de service pour un courrier entrant, que l'accueil transfère ensuite, mais le garde obligatoire pour un sortant.
            'service_id' => $this->sens === 'sortant'
                ? ['required', 'integer', 'exists:services,id']
                : ['nullable', 'integer', 'exists:services,id'],
            'priorite' => ['required', Rule::in(ListeReference::valeursActives(ListeReference::PRIORITE))],
            'confidentialite' => ['required', 'integer', 'between:1,'.User::niveauConfidentialiteMax()],
        ];
    }

    public function estUnSinistre(): bool
    {
        return str_contains(ClassificationService::normaliser($this->type_document), 'sinistre');
    }
}
