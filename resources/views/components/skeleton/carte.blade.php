{{-- Squelette d'une carte à contenu libre : un titre, puis des champs de formulaire, des lignes de texte ou un bloc. --}}
@props(['champs' => 0, 'lignes' => 0, 'bloc' => null, 'colonnes' => 'sm:grid-cols-2'])

<div {{ $attributes->class('space-y-5 rounded-2xl border border-brand-border bg-white p-5 md:p-6 dark:border-zinc-800 dark:bg-zinc-900') }}>
    <div class="skeleton h-5 w-40 max-w-full rounded"></div>
    @if ($bloc)
        <div class="skeleton w-full rounded-xl {{ $bloc }}"></div>
    @endif
    @if ($champs > 0)
        <div class="grid gap-4 {{ $colonnes }}">
            @for ($i = 0; $i < $champs; $i++)
                <div class="space-y-2">
                    <div class="skeleton h-3.5 w-24 rounded"></div>
                    <div class="skeleton h-11 w-full rounded-lg"></div>
                </div>
            @endfor
        </div>
    @endif
    @for ($i = 0; $i < $lignes; $i++)
        <div class="skeleton h-4 rounded" style="width: {{ [80, 60, 70, 50, 90, 65][$i % 6] }}%"></div>
    @endfor
</div>
