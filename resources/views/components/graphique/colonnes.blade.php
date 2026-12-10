{{-- Colonnes groupées par période, comme « Monthly Sales » du modèle ; légende dès qu'il y a deux séries. --}}
{{-- $periodes : [['court' => 'Janv.', 'libelle' => 'Janvier 2026', 'valeurs' => [n, n]]] ; $series : noms des séries. --}}
@props(['periodes', 'series'])

@php
    $maximum = max(1, ...array_merge(...array_column($periodes, 'valeurs')));
    // Arrondit le haut de l'échelle à un multiple de quatre, pour des graduations entières.
    $haut = max(4, (int) ceil($maximum / 4) * 4);
@endphp
@if (count($series) > 1)
    <ul class="mb-4 flex flex-wrap gap-4 text-sm text-zinc-600 dark:text-zinc-400">
        @foreach ($series as $serie)
            <li class="flex items-center gap-2"><span class="size-2.5 rounded-full" style="background: var(--graphe-{{ $loop->iteration }})"></span>{{ $serie }}</li>
        @endforeach
    </ul>
@endif
<div class="flex gap-3" aria-hidden="true">
    <div class="flex h-56 flex-col justify-between text-end text-xs leading-none text-zinc-500 dark:text-zinc-400">
        @foreach (range(4, 0) as $pas)<span class="-my-1.5">{{ intdiv($haut, 4) * $pas }}</span>@endforeach
    </div>
    <div class="min-w-0 flex-1">
        <div class="relative h-56">
            <div class="absolute inset-0 flex flex-col justify-between">
                @foreach (range(0, 4) as $ligne)<div class="h-px bg-zinc-100 dark:bg-white/5"></div>@endforeach
            </div>
            <div class="relative flex h-full items-end gap-1">
                @foreach ($periodes as $periode)
                    <div class="group relative flex h-full flex-1 items-end justify-center gap-0.5">
                        @foreach ($periode['valeurs'] as $valeur)
                            <div class="w-full max-w-4 rounded-t transition group-hover:opacity-80" style="height: {{ round(100 * $valeur / $haut, 2) }}%; background: var(--graphe-{{ $loop->iteration }})"></div>
                        @endforeach
                        {{-- Aux deux bords, l'infobulle s'aligne sur les colonnes pour ne pas sortir de la carte. --}}
                        <div @class(['pointer-events-none absolute bottom-full z-10 mb-1 hidden rounded-lg border border-brand-border bg-white px-3 py-2 text-xs whitespace-nowrap shadow-sm group-hover:block dark:bg-zinc-800', 'start-0' => $loop->index < 2, 'end-0' => $loop->remaining < 2])>
                            <p class="font-semibold text-zinc-800 dark:text-white">{{ $periode['libelle'] }}</p>
                            @foreach ($periode['valeurs'] as $valeur)
                                <p class="mt-1 flex items-center gap-1.5 text-zinc-600 dark:text-zinc-300"><span class="size-2 rounded-full" style="background: var(--graphe-{{ $loop->iteration }})"></span>{{ $series[$loop->index] }} : <strong>{{ $valeur }}</strong></p>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
        <div class="mt-2 flex gap-1 text-xs text-zinc-500 dark:text-zinc-400">
            @foreach ($periodes as $periode)<span class="min-w-0 flex-1 truncate text-center">{{ $periode['court'] }}</span>@endforeach
        </div>
    </div>
</div>
{{-- Version lisible par les lecteurs d'écran. --}}
<table class="sr-only">
    <thead><tr><th>{{ __('Période') }}</th>@foreach ($series as $serie)<th>{{ $serie }}</th>@endforeach</tr></thead>
    <tbody>
        @foreach ($periodes as $periode)
            <tr><th scope="row">{{ $periode['libelle'] }}</th>@foreach ($periode['valeurs'] as $valeur)<td>{{ $valeur }}</td>@endforeach</tr>
        @endforeach
    </tbody>
</table>
