{{-- Affiche le squelette d'un panneau latéral : un grand bloc puis des paires libellé et valeur. --}}
@props(['lignes' => 4])
<div class="space-y-4 p-4">
    <div class="skeleton h-40 w-full rounded-lg"></div>
    @for ($i = 0; $i < $lignes; $i++)
        <div class="space-y-1.5">
            <div class="skeleton h-3 w-20 rounded"></div>
            <div class="skeleton h-4 rounded" style="width: {{ [55, 70, 45, 65, 50][$i % 5] }}%"></div>
        </div>
    @endfor
</div>
