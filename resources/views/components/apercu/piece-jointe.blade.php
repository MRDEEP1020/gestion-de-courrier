{{-- Affiche une pièce jointe en aperçu sécurisé, le nom seul tant que le contenu est masqué. --}}
@props(['pieceJointe', 'suffixe' => 'liste', 'reference' => null])

@php
    $modale = 'apercu-pj-'.$pieceJointe->id.'-'.$suffixe;
@endphp

<button type="button" x-on:click="$dispatch('modal-show', { name: @js($modale) })" {{ $attributes->class('inline-flex min-w-0 items-center gap-1.5 text-left text-brand-accent hover:underline') }}>
    <flux:icon.eye variant="micro" class="size-4 shrink-0" />
    <span class="truncate">{{ $pieceJointe->nom_original }}</span>
</button>

<div
    wire:key="{{ $modale }}"
    wire:ignore
    x-data="{
        erreur: null,
        zoom: 100,
        pageActuelle: 1,
        numPages: 1,
        url: @js(route('apercus.manifeste', ['piece-jointe', $pieceJointe->id])),
        instance() {
            const apercu = window.DocumentPreview.obtenir(this.url + ':' + @js($suffixe));
            apercu.boite = document.getElementById(@js($modale.'-corps'));
            apercu.conteneur = document.getElementById(@js($modale.'-conteneur'));

            return apercu;
        },
        async rendre() {
            try {
                // Calcule le zoom à 100 % une fois l'image chargée dans la fenêtre, quand sa taille est connue.
                await new Promise((fin) => requestAnimationFrame(() => fin()));
                const apercu = this.instance();
                window.DocumentPreview.activerDeplacement(apercu.boite);
                window.DocumentPreview.activerZoomMolette(apercu.boite, (pas) => this.zoomer(Math.min(Math.max(this.zoom + pas, 50), 200)));
                await apercu.charger(this.url, apercu.boite, apercu.conteneur, false, true);
                this.zoom = Math.round((apercu.echelle / apercu.echelleBase) * 100);
                this.pageActuelle = apercu.pageActuelle;
                this.numPages = apercu.numPages;
            } catch (e) {
                console.error('[aperçu pièce jointe]', e);
                this.erreur = e.message ?? String(e);
            }
        },
        async zoomer(nouveauZoom) {
            this.zoom = nouveauZoom;

            try {
                await this.instance().zoomer(this.zoom);
            } catch (e) {
                this.erreur = e.message ?? String(e);
            }
        },
        zoomIn() { this.zoomer(Math.min(this.zoom + 25, 200)); },
        zoomOut() { this.zoomer(Math.max(this.zoom - 25, 50)); },
        async pageSuivante() {
            const apercu = this.instance();
            await apercu.pageSuivante();
            this.pageActuelle = apercu.pageActuelle;
        },
        async pagePrecedente() {
            const apercu = this.instance();
            await apercu.pagePrecedente();
            this.pageActuelle = apercu.pageActuelle;
        },
    }"
    x-on:modal-show.document="if ($event.detail.name === @js($modale)) { rendre(); }"
>
    {{-- Impose la hauteur sur la fenêtre elle-même, sans forcer son affichage. --}}
    <flux:modal :name="$modale" variant="bare" class="h-[88vh]! max-h-[88vh]! w-full! max-w-5xl! overflow-hidden! rounded-xl! bg-white! p-0! shadow-lg! dark:bg-zinc-900!">
        <div class="flex h-full min-h-0 flex-col">
            <x-apercu.barre-outils
                variant="modale"
                :nom-fichier="$pieceJointe->nom_original"
                :numero-reference="$reference"
                :fermer-modale="$modale"
            />
            <x-apercu.visionneuse :id="$modale" grandir />
        </div>
    </flux:modal>
</div>
