{{-- Demande de confirmer l'adresse e-mail avant d'utiliser GEC. --}}
<x-layouts::auth :title="__('Vérification de l\'adresse e-mail')">
    <div class="mt-4 flex flex-col gap-6">
        <flux:text class="text-center">
            {{ __('Confirmez votre adresse e-mail en cliquant sur le lien que nous venons de vous envoyer.') }}
        </flux:text>

        @if (session('status') == 'verification-link-sent')
            <flux:text class="text-center font-medium text-brand-success">
                {{ __('Un nouveau lien de vérification vient d\'être envoyé à votre adresse e-mail.') }}
            </flux:text>
        @endif

        <div class="flex flex-col items-center justify-between space-y-3">
            <form method="POST" action="{{ route('verification.send') }}">
                @csrf
                <x-bouton-envoi class="w-full" :chargement="__('Envoi…')">
                    {{ __('Renvoyer l\'e-mail de vérification') }}
                </x-bouton-envoi>
            </form>

            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <x-bouton-envoi variant="ghost" class="text-sm cursor-pointer" data-test="logout-button" :chargement="__('Déconnexion…')">
                    {{ __('Se déconnecter') }}
                </x-bouton-envoi>
            </form>
        </div>
    </div>
</x-layouts::auth>
