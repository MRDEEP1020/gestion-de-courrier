{{-- Lien de notification ouvert sur un navigateur où une autre personne est connectée (poste partagé) : on demande avant de changer de compte. --}}
<x-layouts::auth.split :title="__('Changer de compte')">
    <div class="flex flex-col gap-6">
        <div>
            <h1 class="text-2xl font-semibold tracking-tight text-brand-text-primary dark:text-white">{{ __('Ce lien est destiné à :nom', ['nom' => $destinataire->name]) }}</h1>
            <p class="mt-2 text-brand-text-secondary dark:text-zinc-400">
                {{ __('Vous êtes connecté sur ce navigateur en tant que :nom. Continuer vous déconnecte et ouvre la page pour :destinataire.', ['nom' => $actuel->name, 'destinataire' => $destinataire->name]) }}
            </p>
        </div>

        <form method="POST" action="{{ request()->fullUrl() }}">
            @csrf
            <x-bouton-envoi class="w-full" icone-fin="arrow-right" :chargement="__('Changement de compte…')">
                {{ __('Continuer en tant que :nom', ['nom' => $destinataire->name]) }}
            </x-bouton-envoi>
        </form>

        <flux:button :href="route('dashboard')" variant="ghost" class="w-full">
            {{ __('Rester connecté en tant que :nom', ['nom' => $actuel->name]) }}
        </flux:button>
    </div>
</x-layouts::auth.split>
