{{-- Choix d'un nouveau mot de passe depuis le lien reçu par e-mail (« Mot de passe oublié »). --}}
<x-layouts::auth :title="__('Choisir un nouveau mot de passe')">
    <div class="flex flex-col gap-6">
        @if ($lienValide ?? true)
            <x-auth-header :title="__('Choisir un nouveau mot de passe')" :description="__('Saisissez votre nouveau mot de passe ci-dessous.')" />
        @else
            <x-auth-header :title="__('Lien expiré')" :description="__('Ce lien ne peut plus servir.')" />
        @endif

        <!-- Statut de la session -->
        <x-auth-session-status class="text-center" :status="session('status')" />

        @if (! ($lienValide ?? true))
            <div class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-center text-sm text-amber-900" data-test="lien-invalide">
                {{ __('Ce lien a déjà été utilisé ou a expiré. Demandez-en un nouveau pour changer votre mot de passe.') }}
            </div>
        @else
        <form method="POST" action="{{ route('password.update') }}" class="flex flex-col gap-6">
            @csrf
            <!-- Jeton -->
            <input type="hidden" name="token" value="{{ request()->route('token') }}">

            <!-- Adresse e-mail -->
            <flux:input
                name="email"
                value="{{ request('email') }}"
                :label="__('Adresse e-mail')"
                type="email"
                required
                autocomplete="email"
            />

            <!-- Mot de passe -->
            <flux:input
                name="password"
                :label="__('Nouveau mot de passe')"
                type="password"
                required
                autocomplete="new-password"
                :placeholder="__('Nouveau mot de passe')"
                passwordrules="{{ \Illuminate\Validation\Rules\Password::defaults()->toPasswordRulesString() }}"
                viewable
            />

            <!-- Confirmation du mot de passe -->
            <flux:input
                name="password_confirmation"
                :label="__('Confirmer le mot de passe')"
                type="password"
                required
                autocomplete="new-password"
                :placeholder="__('Confirmer le mot de passe')"
                passwordrules="{{ \Illuminate\Validation\Rules\Password::defaults()->toPasswordRulesString() }}"
                viewable
            />

            <div class="flex items-center justify-end">
                <x-bouton-envoi class="w-full" data-test="reset-password-button" :chargement="__('Enregistrement…')">
                    {{ __('Enregistrer le nouveau mot de passe') }}
                </x-bouton-envoi>
            </div>
        </form>
        @endif

        <div class="text-center text-sm">
            <flux:link :href="route('password.request')" wire:navigate>{{ __('Lien expiré ou invalide ? Demander un nouveau lien') }}</flux:link>
        </div>
    </div>
</x-layouts::auth>
