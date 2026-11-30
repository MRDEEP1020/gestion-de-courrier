{{-- Affiche le squelette d'une page entière (titre, cartes de chiffres, tableau) pendant un changement de page. --}}
{{-- Caché au départ ; app.js retire la classe hidden de #squelette-page quand la page suivante tarde à arriver. --}}
<div id="squelette-page" class="squelette-page hidden" role="status" aria-live="polite" aria-hidden="true">
    <div class="space-y-6">
        <div class="flex items-stretch gap-3">
            <div class="skeleton w-1 rounded-full"></div>
            <div class="space-y-2">
                <div class="skeleton h-7 w-64 rounded"></div>
                <div class="skeleton h-4 w-96 max-w-full rounded"></div>
            </div>
        </div>

        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            @for ($i = 0; $i < 4; $i++)
                <x-skeleton.card />
            @endfor
        </div>

        <div class="overflow-hidden rounded-2xl border border-brand-border bg-white shadow-sm dark:border-zinc-700 dark:bg-zinc-900">
            <div class="flex flex-wrap gap-3 border-b border-brand-border p-4 dark:border-zinc-700">
                <div class="skeleton h-9 w-56 rounded-lg"></div>
                <div class="skeleton h-9 w-40 rounded-lg"></div>
                <div class="skeleton h-9 w-40 rounded-lg"></div>
            </div>
            <table class="w-full text-sm">
                <tbody>
                    <x-skeleton.table-rows :cols="6" :rows="7" />
                </tbody>
            </table>
        </div>
    </div>
    <span class="sr-only">{{ __('Chargement…') }}</span>
</div>
