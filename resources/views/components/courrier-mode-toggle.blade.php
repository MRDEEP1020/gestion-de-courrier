{{-- Bascule entre le mode normal et le mode confidentiel sur la même page. --}}
@props(['actuel'])

@can('creerConfidentiel', App\Models\Courrier::class)
    <div class="mb-6 inline-flex rounded-xl border border-brand-border bg-white p-1 shadow-sm dark:border-zinc-700 dark:bg-zinc-900">
        <button type="button" wire:click="basculerModeConfidentiel(false)"
            class="rounded-lg px-4 py-2 text-sm font-medium transition {{ $actuel === 'normal' ? 'bg-brand-navy text-white' : 'text-brand-text-secondary hover:bg-brand-surface-soft' }}">
            {{ __('Courrier normal') }}
        </button>
        <button type="button" wire:click="basculerModeConfidentiel(true)"
            class="flex items-center gap-1.5 rounded-lg px-4 py-2 text-sm font-medium transition {{ $actuel === 'confidentiel' ? 'bg-brand-navy text-white' : 'text-brand-text-secondary hover:bg-brand-surface-soft' }}">
            <flux:icon.lock-closed class="size-3.5" />
            {{ __('Pli confidentiel') }}
        </button>
    </div>
@endcan
