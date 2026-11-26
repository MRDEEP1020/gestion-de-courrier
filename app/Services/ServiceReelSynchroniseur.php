<?php

namespace App\Services;

use App\Models\OrganizationUnit;
use App\Models\Service;
use Illuminate\Support\Str;

// Relie chaque service créé dans l'organigramme à la table des services, que le reste de l'application utilise, quand on l'appelle explicitement.
class ServiceReelSynchroniseur
{
    // Relie aussi les directions et le site, qui peuvent recevoir un courrier, la société restant purement structurelle.
    public const TYPES_SYNCHRONISES = [OrganizationUnit::TYPE_SITE, OrganizationUnit::TYPE_DIRECTION, OrganizationUnit::TYPE_DEPARTMENT, OrganizationUnit::TYPE_SERVICE, OrganizationUnit::TYPE_SUB_SERVICE];

    // Ne propage un renommage ou un changement de responsable que si le nœud et le service étaient alignés.
    public function synchroniser(OrganizationUnit $unite, ?array $avant = null): void
    {
        if (! in_array($unite->type, self::TYPES_SYNCHRONISES, true)) {
            return;
        }

        if ($unite->service_id === null) {
            $this->relierOuCreer($unite);

            return;
        }

        $service = $unite->service;

        if ($service === null) {
            return;
        }

        $modifs = [];

        // Ne vérifie plus l'unicité du nom, deux sites pouvant avoir un service de même nom, et protège seulement un service partagé contre un renommage involontaire.
        $ancienNom = $avant['name'] ?? $unite->name;
        if ($service->nom === $ancienNom && $service->nom !== $unite->name) {
            $modifs['nom'] = $unite->name;
        }

        $ancienResponsable = $avant['responsible_user_id'] ?? null;
        if ($unite->responsible_user_id !== null
            && ($service->responsable_id === null || $service->responsable_id === $ancienResponsable)) {
            $modifs['responsable_id'] = $unite->responsible_user_id;
        }

        $modifs['actif'] = $this->doitEtreActif($service, $unite);

        $service->update($modifs);
    }

    // Relie un service de même nom du même site, sinon en crée un nouveau, chaque agence ayant ses propres services.
    private function relierOuCreer(OrganizationUnit $unite): void
    {
        $siteId = $this->siteAncetreId($unite);
        $service = $this->serviceExistantDansLeMemeSite($unite, $siteId)
            ?? Service::create([
                'nom' => $unite->name,
                'code' => $this->codeUnique($unite->code, $unite->name),
                'responsable_id' => $unite->responsible_user_id,
                'actif' => $unite->estActif(),
            ]);

        if ($service->responsable_id === null && $unite->responsible_user_id !== null) {
            $service->update(['responsable_id' => $unite->responsible_user_id]);
        }

        $unite->update(['service_id' => $service->id]);
    }

    // Cherche un service de même nom relié à un autre nœud du même site, sans regarder les nœuds pas encore synchronisés.
    private function serviceExistantDansLeMemeSite(OrganizationUnit $unite, ?int $siteId): ?Service
    {
        $candidats = OrganizationUnit::where('name', $unite->name)
            ->whereKeyNot($unite->id)
            ->whereIn('type', self::TYPES_SYNCHRONISES)
            ->whereNotNull('service_id')
            ->get();

        foreach ($candidats as $candidat) {
            if ($this->siteAncetreId($candidat) === $siteId) {
                return $candidat->service;
            }
        }

        return null;
    }

    // Remonte jusqu'au site racine, ou rien si le nœud n'en a pas.
    private function siteAncetreId(OrganizationUnit $unite): ?int
    {
        $courant = $unite;
        $profondeur = 0;

        while ($courant !== null && $courant->type !== OrganizationUnit::TYPE_SITE && $profondeur < 10) {
            $courant = $courant->parent_id !== null ? OrganizationUnit::find($courant->parent_id) : null;
            $profondeur++;
        }

        return $courant?->type === OrganizationUnit::TYPE_SITE ? $courant->id : null;
    }

    // Garde un service partagé actif tant qu'un nœud actif l'utilise.
    private function doitEtreActif(Service $service, OrganizationUnit $unite): bool
    {
        if ($unite->estActif()) {
            return true;
        }

        return OrganizationUnit::where('service_id', $service->id)
            ->whereKeyNot($unite->id)
            ->where('status', OrganizationUnit::STATUT_ACTIF)
            ->exists();
    }

    // Donne un code unique de 10 caractères au plus, tiré du nœud ou des initiales de son nom, avec un suffixe en cas de collision.
    private function codeUnique(?string $codeNoeud, string $nom): string
    {
        $base = Str::upper(Str::ascii((string) $codeNoeud));
        $base = preg_replace('/[^A-Z0-9-]/', '', $base);

        if ($base === '' || strlen($base) > 10) {
            $mots = preg_split('/[^A-Za-z0-9]+/', Str::ascii($nom), -1, PREG_SPLIT_NO_EMPTY);
            $base = Str::upper(count($mots) > 1
                ? implode('', array_map(fn ($m) => $m[0], $mots))
                : substr($mots[0] ?? 'SRV', 0, 6));
            $base = substr($base, 0, 6) ?: 'SRV';
        }

        $code = $base;
        $i = 2;

        while (Service::where('code', $code)->exists()) {
            $suffixe = '-'.$i++;
            $code = substr($base, 0, 10 - strlen($suffixe)).$suffixe;
        }

        return $code;
    }
}
