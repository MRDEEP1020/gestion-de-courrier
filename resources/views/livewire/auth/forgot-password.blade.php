{{-- Demande d'un lien de réinitialisation du mot de passe, envoyé par e-mail. --}}
<x-layouts::auth :title="__('Mot de passe oublié')">
    <div class="flex flex-col gap-6">
        <x-auth-header :title="__('Mot de passe oublié')" :description="__('Saisissez votre adresse e-mail : vous recevrez un lien pour choisir un nouveau mot de passe.')" />

        <!-- Statut de la session -->
        <x-auth-session-status class="text-center" :status="session('status')" />

        <form method="POST" action="{{ route('password.email') }}" class="flex flex-col gap-6">
            @csrf

            <!-- Adresse e-mail -->
            <flux:input
                name="email"
                :label="__('Adresse e-mail')"
                type="email"
                required
                autofocus
                :placeholder="__('prenom.nom@exemple.com')"
            />

            <x-bouton-envoi class="w-full" data-test="email-password-reset-link-button" :chargement="__('Envoi du lien…')">
                {{ __('Recevoir le lien par e-mail') }}
            </x-bouton-envoi>
        </form>

        <div class="text-center text-sm text-zinc-500">
            <flux:link :href="route('login')" wire:navigate>{{ __('Retour à la connexion') }}</flux:link>
        </div>
    </div>
</x-layouts::auth>
