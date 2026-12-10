{{-- Affiche le corps commun des pages d'erreur. --}}
<div class="mx-auto flex min-h-[70vh] max-w-2xl flex-col items-center justify-center gap-6 px-4 py-12 text-center">
    <div class="flex size-16 items-center justify-center rounded-2xl" style="background: {{ $ton }}1A; color: {{ $ton }}">
        <flux:icon :icon="$icone" class="size-8" />
    </div>

    <div class="space-y-2">
        <p class="text-sm font-semibold uppercase tracking-wider" style="color: {{ $ton }}">{{ __('Erreur :code', ['code' => $code]) }}</p>
        <flux:heading level="1" size="xl">{{ $titre }}</flux:heading>
        <flux:text class="text-brand-text-secondary">{{ $message }}</flux:text>
    </div>

    @if ($causes !== [])
        <div class="w-full rounded-2xl border border-brand-border bg-white p-4 text-left dark:border-zinc-800 dark:bg-zinc-900">
            <flux:text class="mb-2 font-medium text-zinc-700 dark:text-zinc-200">{{ __('Raisons possibles :') }}</flux:text>
            <ul class="list-disc space-y-1.5 ps-5 text-sm text-brand-text-secondary">
                @foreach ($causes as $cause)<li>{{ $cause }}</li>@endforeach
            </ul>
        </div>
    @endif

    @if ($conseils !== [])
        <div class="w-full rounded-2xl border border-brand-border bg-white p-4 text-left dark:border-zinc-800 dark:bg-zinc-900">
            <flux:text class="mb-2 font-medium text-zinc-700 dark:text-zinc-200">{{ __('Que faire ?') }}</flux:text>
            <ol class="list-decimal space-y-1.5 ps-5 text-sm text-brand-text-secondary">
                @foreach ($conseils as $conseil)<li>{{ $conseil }}</li>@endforeach
            </ol>
        </div>
    @endif

    @if ($details)
        <flux:text class="text-sm text-zinc-500">{{ $details }}</flux:text>
    @endif

    <div class="flex flex-wrap items-center justify-center gap-3">
        @if ($reessayer && $ici)
            <flux:button variant="primary" icon="arrow-path" :href="$ici">{{ __('Réessayer') }}</flux:button>
            <flux:button :href="$versAccueil" icon="home">{{ $libelleAccueil }}</flux:button>
        @else
            <flux:button variant="primary" icon="home" :href="$versAccueil">{{ $libelleAccueil }}</flux:button>
        @endif
        <flux:button variant="ghost" icon="arrow-left" :href="$retour">{{ __('Page précédente') }}</flux:button>
    </div>

    <div class="flex flex-col items-center gap-2">
        <img src="{{ asset('images/nsia-logo-hd.png') }}" alt="NSIA Assurances" class="h-9 w-auto">
        <flux:text class="text-xs text-zinc-500">{{ __('GEC — Gestion Électronique du Courrier') }}</flux:text>
    </div>
</div>
