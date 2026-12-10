{{-- Montre l'aperçu de la signature électronique, avec le nom tel qu'il apparaîtra. --}}
@props(['nom'])
<div class="rounded-xl border border-dashed border-brand-navy/40 bg-white px-4 py-3 text-center dark:border-zinc-600 dark:bg-zinc-900">
    <div class="text-xs font-semibold uppercase tracking-wide text-zinc-500">{{ __('Votre signature') }}</div>
    <div class="mt-1 font-serif text-2xl italic text-brand-navy dark:text-zinc-100">{{ $nom }}</div>
    <div class="mt-0.5 text-xs text-zinc-500">{{ __('Signé électroniquement dans GEC - :date', ['date' => now()->format(__('d/m/Y à H:i'))]) }}</div>
</div>
