{{-- Part des courriers en cours dont la date limite n'est pas dépassée, en demi-cercle comme dans le modèle. --}}
@props(['delais'])

<div class="overflow-hidden rounded-2xl border border-brand-border bg-zinc-100 dark:border-zinc-800 dark:bg-white/5">
    <div class="rounded-b-2xl bg-white p-5 md:p-6 dark:bg-zinc-900">
        <flux:heading level="2">{{ __('Respect des délais') }}</flux:heading>
        <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">{{ __('Courriers en cours encore dans les délais') }}</p>

        <div class="relative mx-auto mt-4 max-w-72">
            <svg viewBox="0 0 200 110" class="w-full" role="img" aria-label="{{ $delais['taux'] === null ? __('Aucun courrier en cours') : $delais['taux'].' %' }}">
                <path d="M 15 100 A 85 85 0 0 1 185 100" fill="none" stroke-width="12" stroke-linecap="round" class="stroke-zinc-200 dark:stroke-zinc-800" />
                @if (($delais['taux'] ?? 0) > 0)
                    <path d="M 15 100 A 85 85 0 0 1 185 100" fill="none" stroke-width="12" stroke-linecap="round" pathLength="100" stroke-dasharray="{{ $delais['taux'] }} 100" class="stroke-brand-accent" />
                @endif
            </svg>
            <div class="absolute inset-x-0 bottom-0 text-center">
                <span class="text-4xl font-semibold text-zinc-800 dark:text-white/90">{{ $delais['taux'] === null ? '—' : $delais['taux'].' %' }}</span>
            </div>
        </div>
    </div>
    <dl class="grid grid-cols-3 divide-x divide-zinc-200 py-4 text-center dark:divide-zinc-800">
        @foreach ([__('En cours') => $delais['actifs'], __('Dans les délais') => $delais['actifs'] - $delais['retard'], __('Hors délais') => $delais['retard']] as $libelle => $nombre)
            <div class="px-2">
                <dt class="text-xs text-zinc-500 dark:text-zinc-400">{{ $libelle }}</dt>
                <dd class="mt-1 text-lg font-semibold text-zinc-800 dark:text-white/90">{{ $nombre }}</dd>
            </div>
        @endforeach
    </dl>
</div>
