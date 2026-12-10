{{-- Bascule entre le mode normal et le mode confidentiel sur la même page. --}}
@props(['actuel'])

@can('creerConfidentiel', App\Models\Courrier::class)
    <div class="mb-6 inline-flex gap-0.5 rounded-lg bg-zinc-100 p-0.5 dark:bg-zinc-900">
        <button type="button" wire:click="basculerModeConfidentiel(false)"
            class="rounded-lg px-4 py-2 text-sm font-medium transition {{ $actuel === 'normal' ? 'bg-white text-zinc-900 shadow-xs dark:bg-zinc-800 dark:text-white' : 'text-zinc-500 hover:text-zinc-900 dark:text-zinc-400 dark:hover:text-white' }}">
            {{ __('Courrier normal') }}
        </button>
        <button type="button" wire:click="basculerModeConfidentiel(true)"
            class="flex items-center gap-1.5 rounded-lg px-4 py-2 text-sm font-medium transition {{ $actuel === 'confidentiel' ? 'bg-white text-zinc-900 shadow-xs dark:bg-zinc-800 dark:text-white' : 'text-zinc-500 hover:text-zinc-900 dark:text-zinc-400 dark:hover:text-white' }}">
            <flux:icon.lock-closed class="size-3.5" />
            {{ __('Pli confidentiel') }}
        </button>
    </div>
@endcan
