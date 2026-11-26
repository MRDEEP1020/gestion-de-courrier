<?php

namespace App\Livewire\Backend;

use App\Concerns\AjoutPiecesJointes;
use App\Jobs\IndexCourrierJob;
use App\Livewire\Backend\Forms\CourrierForm;
use App\Models\Courrier;
use App\Models\CourrierHistorique;
use App\Models\Service;
use App\Services\PieceJointeService;
use Carbon\CarbonInterface;     
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

#[Title('Modifier un courrier')]
class EditForm extends Component
{
    // Permet d'ajouter plusieurs pièces jointes d'un coup.
    use AjoutPiecesJointes;
    use WithFileUploads;

    // Ne garde que l'identifiant du courrier, jamais le modèle complet.
    public int $courrierId;

    public CourrierForm $form;

    public string $numeroReference = '';

    // Conserve une valeur de type de document hors liste pour qu'elle reste modifiable.
    public bool $typeDocumentPersonnalise = false;

    // Champs ajoutés à la fiche du courrier, tous facultatifs.
    public ?int $directionOrigineId = null;

    public ?string $echeance = null;

    public ?string $typeTraitement = null;

    public ?string $expediteurFonction = null;

    public ?string $noteInterne = null;

    // Champs de la fiche détail, rendus modifiables ici aussi.
    public ?string $dossierReference = null;

    public ?int $slaJours = null;

    // Le « Service responsable » n'est plus affiché, la colonne reste en base.

    public ?string $referenceExterne = null;

    public function mount(int $courrierId): void
    {
        $courrier = Courrier::findOrFail($courrierId);

        // Vérifie les droits côté serveur au lieu de faire confiance à l'identifiant envoyé par le navigateur.
        $this->authorize('update', $courrier);

        $this->courrierId = $courrierId;
        $this->numeroReference = $courrier->numero_reference;

        $this->form->sens = $courrier->sens;
        $this->form->date_mouvement = $courrier->date_mouvement->format('Y-m-d');
        $this->form->expediteur_nom = $courrier->expediteur_nom;
        $this->form->expediteur_organisation = $courrier->expediteur_organisation;
        $this->form->expediteur_telephone = $courrier->expediteur_telephone;
        $this->form->expediteur_email = $courrier->expediteur_email;
        $this->form->expediteur_adresse = $courrier->expediteur_adresse;
        $this->form->expediteur_rc = $courrier->expediteur_rc;
        $this->form->expediteur_niu = $courrier->expediteur_niu;
        $this->form->destinataire = $courrier->destinataire;
        $this->form->objet = $courrier->objet;
        $this->form->type_document = $courrier->type_document;
        $this->form->sous_type_sinistre = $courrier->sous_type_sinistre;
        $this->form->mode_reception = $courrier->mode_reception;
        $this->form->service_id = $courrier->service_id;
        $this->form->priorite = $courrier->priorite;
        $this->form->confidentialite = $courrier->confidentialite;

        $this->directionOrigineId = $courrier->direction_origine_id;
        $this->echeance = $courrier->echeance?->format('Y-m-d');
        $this->typeTraitement = $courrier->type_traitement;
        $this->expediteurFonction = $courrier->expediteur_fonction;
        $this->noteInterne = $courrier->note_interne;
        $this->dossierReference = $courrier->dossier_reference;
        $this->slaJours = $courrier->sla_jours;
        $this->referenceExterne = $courrier->reference_externe;

        $this->typeDocumentPersonnalise = $this->form->type_document !== ''
            && ! in_array($this->form->type_document, CourrierForm::typesDocument(), true);
    }

    // Passe du choix de la liste au champ libre.
    public function updatedFormTypeDocument(string $valeur): void
    {
        if ($valeur === '__autre__') {
            $this->typeDocumentPersonnalise = true;
            $this->form->type_document = '';
        }
    }

    // Revient du champ libre à la liste.
    public function choisirTypeDocumentDansLaListe(): void
    {
        $this->typeDocumentPersonnalise = false;
        $this->form->type_document = '';
    }

    #[Computed]
    public function services()
    {
        return Service::query()->where('actif', true)->orderBy('nom')->get(['id', 'nom']);
    }

    // Recharge le courrier à chaque requête et revérifie le droit d'access, car l'identifiant peut être modifié côté client.
    #[Computed]
    public function courrier(): Courrier
    {
        $courrier = Courrier::query()->with(['piecesJointes'])->findOrFail($this->courrierId);

        $this->authorize('view', $courrier);

        return $courrier;
    }

    public function enregistrerModification(PieceJointeService $pieceJointeService): void
    {
        $courrier = Courrier::findOrFail($this->courrierId);

        $this->authorize('update', $courrier);

        // Convertit le choix vide du sélecteur en valeur nulle avant la validation.
        $this->form->sous_type_sinistre = $this->form->sous_type_sinistre ?: null;

        $data = $this->form->validate();
        $donneesSupplementaires = $this->validate([
            'directionOrigineId' => ['nullable', 'integer', 'exists:services,id'],
            'echeance' => ['nullable', 'date'],
            'typeTraitement' => ['nullable', 'string', 'max:255'],
            'expediteurFonction' => ['nullable', 'string', 'max:255'],
            'noteInterne' => ['nullable', 'string', 'max:1000'],
            'dossierReference' => ['nullable', 'string', 'max:255'],
            'slaJours' => ['nullable', 'integer', 'min:0', 'max:365'],
            'referenceExterne' => ['nullable', 'string', 'max:255'],
            ...$this->reglesPiecesJointes(),
        ]);
        unset($donneesSupplementaires['piecesJointes']);

        $data = array_merge($data, [
            'direction_origine_id' => $donneesSupplementaires['directionOrigineId'],
            'echeance' => $donneesSupplementaires['echeance'],
            'type_traitement' => $donneesSupplementaires['typeTraitement'],
            'expediteur_fonction' => $donneesSupplementaires['expediteurFonction'],
            'note_interne' => $donneesSupplementaires['noteInterne'],
            'dossier_reference' => $donneesSupplementaires['dossierReference'],
            'sla_jours' => $donneesSupplementaires['slaJours'],
            'reference_externe' => $donneesSupplementaires['referenceExterne'],
        ]);

        // Ignore le service envoyé pour un courrier entrant, dont le service ne change que par le circuit.
        if ($data['sens'] === 'entrant') {
            $data['service_id'] = $courrier->sens === 'sortant' ? null : $courrier->service_id;
        }

        $champsModifies = [];

        DB::transaction(function () use ($courrier, $data, &$champsModifies) {
            $champsModifies = $this->champsModifies($courrier, $data);

            if ($champsModifies === []) {
                return;
            }

            // Le courrier porte déjà les nouvelles valeurs après la comparaison des champs.
            $courrier->save();

            // Enregistrement de la modification dans l'historique du courrier.
            CourrierHistorique::create([
                'courrier_id' => $courrier->id,
                'auteur_id' => Auth::id(),
                'action' => 'modification',
                'commentaire' => 'Champs modifiés : '.implode(', ', $champsModifies),
            ]);
        });

        // Rejoue le classement automatique quand l'objet ou l'expéditeur change.
        if (array_intersect($champsModifies, ['objet', 'expediteur_nom', 'expediteur_organisation']) !== []) {
            IndexCourrierJob::dispatch($courrier)->onQueue('indexation');
        }

        $echecs = $this->attacherPiecesJointes($courrier, $pieceJointeService);
        $avertissementPieceJointe = $echecs > 0
            ? __('Courrier mis à jour, mais :n pièce(s) jointe(s) n\'ont pas pu être stockée(s) (stockage indisponible).', ['n' => $echecs])
            : null;

        Flux::toast(
            variant: $avertissementPieceJointe ? 'warning' : 'success',
            text: $avertissementPieceJointe ?? __('Courrier mis à jour.'),
        );

        $this->redirect(route('courriers.show', ['courrierId' => $this->courrierId]), navigate: true);
    }

    // Comparesont des valeurs déjà converties plutôt que les valeurs brutes, pour éviter les faux changements sur les dates.
    private function champsModifies(Courrier $courrier, array $data): array
    {
        $avant = [];
        foreach (array_keys($data) as $champ) {
            $avant[$champ] = $courrier->{$champ};
        }

        $courrier->fill($data);

        $modifies = [];
        foreach ($avant as $champ => $valeurAvant) {
            $valeurApres = $courrier->{$champ};

            $inchange = $valeurAvant instanceof CarbonInterface && $valeurApres instanceof CarbonInterface
                ? $valeurAvant->equalTo($valeurApres)
                : $valeurAvant === $valeurApres;

            if (! $inchange) {
                $modifies[] = $champ;
            }
        }

        return $modifies;
    }

    public function render()
    {
        return view('frontend::editForm');
    }
}
