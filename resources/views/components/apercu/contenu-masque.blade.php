{{-- Remplace l'aperçu tant que le service destinataire n'a pas accepté le courrier. --}}
<div class="relative flex h-56 flex-col items-center justify-center overflow-hidden rounded-lg border border-brand-border bg-white text-center" aria-live="polite">
    <div class="pointer-events-none absolute inset-0 space-y-3 p-6 blur-sm" aria-hidden="true">
        <div class="h-3 w-2/3 rounded bg-zinc-300"></div>
        <div class="h-3 w-full rounded bg-zinc-200"></div>
        <div class="h-3 w-5/6 rounded bg-zinc-200"></div>
        <div class="h-3 w-full rounded bg-zinc-200"></div>
        <div class="h-3 w-3/4 rounded bg-zinc-200"></div>
        <div class="h-3 w-full rounded bg-zinc-200"></div>
        <div class="h-3 w-1/2 rounded bg-zinc-200"></div>
    </div>
    <div class="relative flex flex-col items-center gap-2 px-4">
        <flux:icon.lock-closed class="size-7 text-brand-text-secondary" />
        <span class="text-sm font-medium text-brand-text-primary">{{ __('Contenu visible après acceptation') }}</span>
        <span class="text-xs text-brand-text-secondary">{{ __('Acceptez ce courrier pour afficher le document et ses pièces jointes.') }}</span>
    </div>
</div>
