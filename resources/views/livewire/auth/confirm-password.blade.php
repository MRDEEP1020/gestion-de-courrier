{{-- Demande le mot de passe avant une action sensible. --}}
<x-layouts::auth :title="__('Confirmer votre mot de passe')">
    <div class="flex flex-col gap-6">
        <x-auth-header
            :title="__('Confirmer votre mot de passe')"
            :description="__('Cette partie de GEC est protégée. Saisissez votre mot de passe pour continuer.')"
        />

        <x-auth-session-status class="text-center" :status="session('status')" />

        {{-- Désactive les clés d'accès, la page de sécurité étant retirée. --}}
        @if (Laravel\Fortify\Features::canManagePasskeys())
            <x-passkey-verify
                options-route="passkey.confirm-options"
                submit-route="passkey.confirm"
                :label="__('Confirm with passkey')"
                :loading-label="__('Confirming...')"
                :separator="__('Or confirm with password')"
            />
        @endif

        <form method="POST" action="{{ route('password.confirm.store') }}" class="flex flex-col gap-6">
            @csrf

            <flux:input
                name="password"
                :label="__('Mot de passe')"
                type="password"
                required
                autocomplete="current-password"
                :placeholder="__('Votre mot de passe')"
                viewable
            />

            <x-bouton-envoi class="w-full" data-test="confirm-password-button" :chargement="__('Vérification…')">
                {{ __('Confirmer') }}
            </x-bouton-envoi>
        </form>
    </div>
</x-layouts::auth>
