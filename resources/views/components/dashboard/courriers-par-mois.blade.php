{{-- Courriers entrants des douze derniers mois, en barres (une seule série : le titre la nomme, sans légende). --}}
@props(['mois'])

@php
    // Arrondit le haut de l'échelle à un multiple de quatre, pour des graduations entières.
    $haut = max(4, (int) ceil(max(array_column($mois, 'total')) / 4) * 4);
@endphp
<div class="rounded-2xl border border-brand-border bg-white p-5 md:p-6 dark:border-zinc-800 dark:bg-zinc-900">
    <flux:heading level="2">{{ __('Courriers reçus par mois') }}</flux:heading>
    <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">{{ __('Courriers entrants des douze derniers mois') }}</p>

    <div class="mt-6 flex gap-3" aria-hidden="true">
        <div class="flex h-44 flex-col justify-between text-end text-xs leading-none text-zinc-500 dark:text-zinc-400">
            @foreach (range(4, 0) as $pas)<span class="-my-1.5">{{ intdiv($haut, 4) * $pas }}</span>@endforeach
        </div>
        <div class="min-w-0 flex-1">
            <div class="relative h-44">
                <div class="absolute inset-0 flex flex-col justify-between">
                    @foreach (range(0, 4) as $ligne)<div class="h-px bg-zinc-100 dark:bg-white/5"></div>@endforeach
                </div>
                <div class="relative flex h-full items-end gap-0.5">
                    @foreach ($mois as $m)
                        <div class="group relative flex h-full flex-1 items-end justify-center">
                            <div class="w-full max-w-6 rounded-t bg-brand-accent transition group-hover:bg-brand-accent-medium" style="height: {{ round(100 * $m['total'] / $haut, 2) }}%"></div>
                            {{-- Aux deux bords, l'infobulle s'aligne sur la barre pour ne pas sortir de la carte. --}}
                            <div @class(['pointer-events-none absolute bottom-full z-10 mb-1 hidden rounded-lg border border-brand-border bg-white px-2.5 py-1.5 text-xs whitespace-nowrap shadow-sm group-hover:block dark:bg-zinc-800', 'start-0' => $loop->index < 2, 'end-0' => $loop->remaining < 2])>
                                <span class="font-semibold text-zinc-800 dark:text-white">{{ $m['total'] }}</span>
                                <span class="text-zinc-500 dark:text-zinc-400">· {{ $m['libelle'] }}</span>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
            <div class="mt-2 flex gap-0.5 text-xs text-zinc-500 dark:text-zinc-400">
                @foreach ($mois as $m)<span class="min-w-0 flex-1 truncate text-center">{{ $m['court'] }}</span>@endforeach
            </div>
        </div>
    </div>

    {{-- Version lisible par les lecteurs d'écran. --}}
    <table class="sr-only">
        <caption>{{ __('Courriers reçus par mois') }}</caption>
        <tbody>@foreach ($mois as $m)<tr><th scope="row">{{ $m['libelle'] }}</th><td>{{ $m['total'] }}</td></tr>@endforeach</tbody>
    </table>
</div>
