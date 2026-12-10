<div class="flex items-start gap-4 max-md:flex-col md:gap-6">
    <div class="w-full rounded-2xl border border-brand-border bg-white p-3 md:w-[240px] dark:border-zinc-800 dark:bg-zinc-900">
        {{-- Reprend les libellés et icônes du menu du compte. --}}
        <flux:navlist aria-label="{{ __('Paramètres') }}">
            <flux:navlist.item :href="route('profile.edit')" icon="user-circle" wire:navigate>{{ __('Mon profil') }}</flux:navlist.item>
            <flux:navlist.item :href="route('notifications.edit')" icon="bell" wire:navigate>{{ __('Notifications') }}</flux:navlist.item>
            <flux:navlist.item :href="route('appearance.edit')" icon="swatch" wire:navigate>{{ __('Apparence') }}</flux:navlist.item>
        </flux:navlist>
    </div>

    
    <div class="min-w-0 flex-1 self-stretch rounded-2xl border border-brand-border bg-white p-5 max-md:w-full md:p-6 dark:border-zinc-800 dark:bg-zinc-900">
        <flux:heading>{{ $heading ?? '' }}</flux:heading>
        <flux:subheading>{{ $subheading ?? '' }}</flux:subheading>

        {{-- Passe en deux colonnes pour « Mon profil », avec un aperçu du compte. --}}
        <div @class(['mt-5 w-full', 'max-w-5xl' => $large ?? false, 'max-w-lg' => ! ($large ?? false)])>
            {{ $slot }}
        </div>
    </div>
</div>
