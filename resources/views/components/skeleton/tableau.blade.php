{{-- Squelette d'une carte contenant un tableau, avec son titre en tête si demandé. --}}
@props(['cols' => 6, 'rows' => 6, 'titre' => false])

<div {{ $attributes->class('overflow-hidden rounded-2xl border border-brand-border bg-white dark:border-zinc-800 dark:bg-zinc-900') }}>
    @if ($titre)
        <div class="border-b border-brand-border px-5 py-4 dark:border-zinc-800"><div class="skeleton h-5 w-44 rounded"></div></div>
    @endif
    <table class="w-full">
        <tbody><x-skeleton.table-rows :cols="$cols" :rows="$rows" /></tbody>
    </table>
</div>
