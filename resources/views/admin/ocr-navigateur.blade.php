{{-- Essai de l'OCR dans le navigateur de l'agent : lit un document sans passer par le serveur, pour comparer vitesse et qualité. --}}
<x-layouts::app :title="__('OCR dans le navigateur (essai)')">
    <div class="w-full space-y-6 p-6" x-data="ocrEssai()">
        <div class="titre-avec-barre flex items-stretch gap-3">
            <span class="w-1 rounded-full" style="background: linear-gradient(180deg, #D4A72C, #15296B)"></span>
            <div>
                <flux:heading size="xl" level="1">{{ __('OCR dans le navigateur') }} <span class="text-base font-normal text-zinc-500">({{ __('essai') }})</span></flux:heading>
                <p class="mt-1 text-sm text-zinc-600">{{ __('Le document est lu sur votre poste, avec le français et l\'anglais, sans être envoyé au serveur. Rien n\'est enregistré.') }}</p>
            </div>
        </div>

        <div class="space-y-4 rounded-2xl border border-brand-border bg-white p-6 shadow-sm dark:border-zinc-700 dark:bg-zinc-900">
            <div class="flex flex-wrap items-center gap-3">
                <input type="file" accept=".pdf,.jpg,.jpeg,.png,.tif,.tiff,application/pdf,image/*" x-on:change="choisir($event)" class="block min-w-0 flex-1 text-sm">
                <flux:button variant="primary" icon="document-magnifying-glass" x-on:click="lancer()" x-bind:disabled="!fichier || enCours">
                    <span x-text="enCours ? '{{ __('Lecture en cours…') }}' : '{{ __('Lire le document') }}'"></span>
                </flux:button>
            </div>

            <p x-show="enCours" x-cloak class="text-sm text-zinc-600">
                <span x-text="etape || '{{ __('Chargement du moteur (la première fois seulement)…') }}'"></span>
            </p>
            <p x-show="erreur" x-cloak class="text-sm text-red-600" x-text="erreur"></p>

            {{-- Le document à gauche, ce que l'OCR en a lu à droite. --}}
            <div x-show="fichier" x-cloak class="grid gap-4 lg:grid-cols-2">
                <div class="space-y-3">
                    <div class="text-xs font-semibold uppercase tracking-wide text-zinc-600">{{ __('Document') }}</div>
                    <p x-show="apercuIndisponible" x-cloak class="rounded-lg bg-brand-surface-soft p-3 text-sm text-zinc-600">{{ __('Aperçu indisponible pour ce format (TIFF) : la lecture reste possible si le navigateur sait l\'ouvrir.') }}</p>
                    <div class="max-h-[70vh] space-y-3 overflow-auto rounded-lg border border-brand-border bg-zinc-100 p-3 dark:border-zinc-700 dark:bg-zinc-800">
                        <template x-for="(adresse, i) in pages" x-bind:key="i">
                            <img x-bind:src="adresse" x-bind:alt="'{{ __('Page') }} ' + (i + 1)" class="mx-auto w-full rounded border border-zinc-300 bg-white shadow-sm">
                        </template>
                    </div>
                </div>

                <div class="space-y-3">
                    <div class="text-xs font-semibold uppercase tracking-wide text-zinc-600">{{ __('Texte lu') }}</div>
                    <p x-show="!resultat && !enCours" x-cloak class="rounded-lg bg-brand-surface-soft p-3 text-sm text-zinc-600">{{ __('Cliquez sur « Lire le document » pour voir le texte reconnu.') }}</p>
                    <div x-show="resultat" x-cloak class="space-y-3">
                        <div class="grid grid-cols-3 gap-3 text-center">
                            <div class="rounded-lg bg-brand-surface-soft p-3"><div class="text-xl font-bold" x-text="resultat?.pages"></div><div class="text-xs uppercase text-zinc-600">{{ __('Pages') }}</div></div>
                            <div class="rounded-lg bg-brand-surface-soft p-3"><div class="text-xl font-bold"><span x-text="resultat?.confiance ?? '—'"></span> %</div><div class="text-xs uppercase text-zinc-600">{{ __('Confiance') }}</div></div>
                            <div class="rounded-lg bg-brand-surface-soft p-3"><div class="text-xl font-bold"><span x-text="resultat ? (resultat.duree / 1000).toFixed(1) : ''"></span> s</div><div class="text-xs uppercase text-zinc-600">{{ __('Durée') }}</div></div>
                        </div>
                        <pre class="max-h-[60vh] overflow-auto whitespace-pre-wrap rounded-lg bg-zinc-50 p-3 text-sm dark:bg-zinc-800" x-text="resultat?.texte || '{{ __('Aucun texte lu.') }}'"></pre>
                    </div>
                </div>
            </div>
        </div>
    </div>
</x-layouts::app>
