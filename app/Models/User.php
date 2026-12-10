<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Notifications\ReinitialisationMotDePasseNotification;
use Carbon\CarbonInterface;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;
use NotificationChannels\WebPush\HasPushSubscriptions;

/**
 * @property int $id
 * @property int|null $profil_id
 * @property string $name
 * @property string $email
 * @property string|null $telephone
 * @property string|null $poste
 * @property string|null $photo_path
 * @property bool $actif
 * @property Carbon|null $derniere_connexion_le
 * @property int $niveau_confidentialite
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'email', 'password', 'profil_id', 'service_id', 'telephone', 'poste', 'photo_path', 'actif', 'niveau_confidentialite', 'preferences_notifications'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token', 'mot_de_passe_sauvegarde'])]
class User extends Authenticatable implements HasLocalePreference, PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasPushSubscriptions, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    // Donne une valeur par défaut en mémoire, car la création ne relit pas celle de la base.
    protected $attributes = [
        'actif' => true,
        'niveau_confidentialite' => 1,
    ];

    /**
     * Donne les conversions de types des attributs.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'actif' => 'boolean',
            'derniere_connexion_le' => 'datetime',
            'niveau_confidentialite' => 'integer',
            'preferences_notifications' => 'array',
            // Mot de passe de la copie de secours sur le PC, chiffré en base et jamais exposé.
            'mot_de_passe_sauvegarde' => 'encrypted',
            'mot_de_passe_sauvegarde_le' => 'datetime',
            'mot_de_passe_change_le' => 'datetime',
        ];
    }

    // Envoie les e-mails et notifications dans la langue choisie par la personne ; sans choix, la langue de l'application.
    public function preferredLocale(): ?string
    {
        return $this->langue;
    }

    // Envoie l'e-mail de réinitialisation en file d'attente, avec un lien construit sur l'adresse de l'application.
    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new ReinitialisationMotDePasseNotification($token));
    }

    // Les règles d'accès vérifient le profil de l'utilisateur.
    public function profil(): BelongsTo
    {
        return $this->belongsTo(Profil::class);
    }

    // Service d'appartenance de l'utilisateur.
    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    // Privilèges propres à l'utilisateur, en plus de ceux de son profil.
    public function privilegesDirectes(): BelongsToMany
    {
        return $this->belongsToMany(Privilege::class);
    }

    // Personnes que l'utilisateur peut choisir pour un transfert, définies par l'administrateur.
    public function destinatairesTransfert(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'destinataires_transfert', 'agent_id', 'destinataire_id');
    }

    // Services destinataires possibles d'un pli confidentiel.
    public function destinatairesTransfertServices(): BelongsToMany
    {
        return $this->belongsToMany(Service::class, 'destinataires_transfert_services', 'agent_id', 'service_id');
    }

    // Unités de l'organigramme où l'utilisateur travaille.
    public function organizationUnits(): BelongsToMany
    {
        return $this->belongsToMany(OrganizationUnit::class, 'organization_unit_user')
            ->withPivot(['is_primary', 'role_in_unit'])
            ->withTimestamps();
    }

    // Unités dont l'utilisateur voit les courriers, en plus de son lieu de travail.
    public function organizationUnitsPerimetre(): BelongsToMany
    {
        return $this->belongsToMany(OrganizationUnit::class, 'organization_unit_perimetre_user');
    }

    // Réunit les privilèges du profil et ceux de l'utilisateur.
    public function hasPrivilege(string $cle): bool
    {
        // Interrupteur central des statistiques, réglé dans la configuration.
        if (str_starts_with($cle, 'statistiques.') && ! config('app.statistiques_actives')) {
            return false;
        }

        return $this->privilegesCles()->contains($cle);
    }

    // Calcule l'échéance du mot de passe à partir de son dernier changement, ou de la création du compte.
    public const MOT_DE_PASSE_PREAVIS_JOURS = 7;

    public function motDePasseExpireLe(): ?CarbonInterface
    {
        $jours = (int) Parametre::actuel()->mot_de_passe_expiration_jours;
        $depart = $this->mot_de_passe_change_le ?? $this->created_at;

        return $depart !== null && $jours > 0 ? $depart->copy()->addDays($jours) : null;
    }

    public function doitRenouvelerMotDePasse(): bool
    {
        return $this->motDePasseExpireLe()?->isPast() ?? false;
    }

    /** 'expire', 'bientot' (préavis) ou null. */
    public function raisonRenouvellementMotDePasse(): ?string
    {
        return match (true) {
            $this->doitRenouvelerMotDePasse() => 'expire',
            $this->joursAvantExpirationMotDePasse() !== null => 'bientot',
            default => null,
        };
    }

    // Donne les jours restants quand l'expiration approche, sinon rien.
    public function joursAvantExpirationMotDePasse(): ?int
    {
        $expire = $this->motDePasseExpireLe();

        if ($expire === null || $expire->isPast()) {
            return null;
        }

        $jours = max(1, (int) ceil(now()->diffInDays($expire)));

        return $jours <= self::MOT_DE_PASSE_PREAVIS_JOURS ? $jours : null;
    }

    // Intervalle des relances de retard en heures, de 1 heure à 10 jours.
    public const RELANCE_SLA_HEURES_MAX = 240;

    public function relanceSlaPersonnelleHeures(): ?int
    {
        $preferences = is_array($this->preferences_notifications) ? $this->preferences_notifications : [];

        $heures = match (true) {
            is_numeric($preferences['sla_relance_heures'] ?? null) => (int) $preferences['sla_relance_heures'],
            is_numeric($preferences['sla_relance_jours'] ?? null) => (int) $preferences['sla_relance_jours'] * 24,
            default => null,
        };

        return $heures === null ? null : max(1, min(self::RELANCE_SLA_HEURES_MAX, $heures));
    }

    public function frequenceRelanceSlaHeures(): int
    {
        return $this->relanceSlaPersonnelleHeures() ?? Parametre::actuel()->sla_relance_jours * 24;
    }

    // Garde le résultat pour la durée de la requête, car on vérifie souvent plusieurs droits.
    public function privilegesCles(): Collection
    {
        return once(fn () => ($this->profil?->privileges->pluck('cle') ?? collect())
            ->merge($this->privilegesDirectes->pluck('cle'))
            ->unique());
    }

    // Liste les services des unités placées sous une entité dont l'utilisateur est responsable, en lecture seule.
    public function idsServicesSupervises(): array
    {
        return once(function () {
            $entitesDirigees = OrganizationUnit::where('responsible_user_id', $this->id)->get();

            return $entitesDirigees->isEmpty() ? [] : OrganizationUnit::idsServicesReelsSousArbre($entitesDirigees);
        });
    }

    // Donne les services dont l'utilisateur remplace le chef en ce moment, désigné par l'administrateur.
    public function idsServicesRepresentes(): array
    {
        return once(fn () => Representation::actives()
            ->where('representant_id', $this->id)
            ->pluck('service_id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all());
    }

    // Donne les services que l'utilisateur dirige : ceux dont il est le chef et ceux où il remplace le chef absent.
    public function idsServicesDiriges(): array
    {
        return once(fn () => array_values(array_unique(array_merge(
            Service::where('responsable_id', $this->id)->pluck('id')->map(fn ($id) => (int) $id)->all(),
            $this->idsServicesRepresentes(),
        ))));
    }

    // Donne au représentant la même consultation que le chef remplacé : son entité et les unités qui en dépendent.
    public function idsServicesSupervisesEnRepresentation(): array
    {
        return once(function () {
            if (empty($represente = $this->idsServicesRepresentes())) {
                return [];
            }

            $avecConsultation = Service::with('responsable')->whereIn('id', $represente)->get()
                ->filter(fn (Service $service) => $this->hasPrivilege('courriers.voir_service')
                    || ($service->responsable?->hasPrivilege('courriers.voir_service') ?? false))
                ->pluck('id')
                ->all();

            if ($avecConsultation === []) {
                return [];
            }

            $entites = OrganizationUnit::whereIn('service_id', $avecConsultation)->get();

            return array_values(array_unique(array_merge($avecConsultation, OrganizationUnit::idsServicesReelsSousArbre($entites))));
        });
    }

    // Donne les services dont l'utilisateur voit et signe les décharges : SEULEMENT les siens (son entité, celles où il est rattaché,
    // celles qu'il dirige ou dont il remplace le chef), jamais les entités au-dessus ni celles des autres.
    public function idsServicesDechargeables(): array
    {
        return once(function () {
            $ids = $this->service_id !== null ? [(int) $this->service_id] : [];

            $rattaches = $this->organizationUnits()->whereNotNull('organization_units.service_id')->pluck('organization_units.service_id')->map(fn ($id) => (int) $id)->all();

            return array_values(array_unique(array_merge($ids, $rattaches, $this->idsServicesDiriges())));
        });
    }

    // Donne l'entité affichée dans le menu du compte, selon l'ordre de la colonne « Département ».
    public function entitePrincipale(): ?OrganizationUnit
    {
        return once(fn () => OrganizationUnit::where('responsible_user_id', $this->id)->first()
            ?? $this->organizationUnits()->orderByDesc('organization_unit_user.is_primary')->first()
            ?? ($this->service_id ? OrganizationUnit::where('service_id', $this->service_id)->first() : null));
    }

    /** Donne les initiales de l'utilisateur. */
    public function initials(): string
    {
        $initials = Str::initials($this->name, true);

        return Str::length($initials) > 1
            ? Str::substr($initials, 0, 1).Str::substr($initials, -1)
            : $initials;
    }

    // Donne l'adresse de la photo de profil, servie par l'application, avec les initiales en repli.
    public function photoUrl(): ?string
    {
        return $this->photo_path
            ? route('utilisateurs.photo', ['user' => $this->id, 'v' => substr(md5($this->photo_path), 0, 8)])
            : null;
    }

    // Donne le plafond de confidentialité, relevé pour l'administrateur pour qu'il ne soit pas bloqué sur ses propres courriers.
    public static function niveauConfidentialiteMax(): int
    {
        return Parametre::actuel()->niveau_confidentialite_max;
    }

    public function niveauConfidentialiteEffectif(): int
    {
        return $this->profil?->nom === 'Administrateur' ? self::niveauConfidentialiteMax() : $this->niveau_confidentialite;
    }
}
