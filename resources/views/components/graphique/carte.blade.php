{{-- Carte d'un graphique du modèle TailAdmin : titre, précision éventuelle, puis le graphique. --}}
@props(['titre', 'precision' => null])

<div {{ $attributes->class('rounded-2xl border border-brand-border bg-white p-5 md:p-6 dark:border-zinc-800 dark:bg-zinc-900') }}>
    <h3 class="text-lg font-semibold text-zinc-800 dark:text-white/90">{{ $titre }}</h3>
    @if ($precision)
        <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">{{ $precision }}</p>
    @endif
    <div class="mt-5">{{ $slot }}</div>
</div>
