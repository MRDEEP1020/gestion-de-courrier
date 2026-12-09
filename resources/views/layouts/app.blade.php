{{-- Accès limité à un courrier (lien d'e-mail ou de push sans être connecté) : mise en page sans menu ni navigation. --}}
@if (\App\Services\AccesRestreint::actif())
<x-layouts::app.restreint :title="$title ?? null">
    {{ $slot }}
</x-layouts::app.restreint>
@else
{{-- Pose le fond directement sur la zone de contenu, pas seulement sur le corps de la page. --}}
<x-layouts::app.sidebar :title="$title ?? null">
    <flux:main class="relative bg-brand-surface dark:bg-zinc-800">
        {{-- Squelette de la page, montré par app.js pendant un changement de page (le menu reste visible). --}}
        <x-skeleton.page />
        {{-- Invite à activer les notifications de bureau tant que ce navigateur ne les a pas autorisées (comme WhatsApp Web). --}}
        <x-push-banniere />
        <x-copie-poste banniere />
        {{-- Signale un planificateur arrêté, qui coupe alertes, relances, archivage et contrôles sans erreur visible. --}}
        @if (auth()->user()?->hasPrivilege('administration.audit') && ! App\Services\EtatSysteme::planificateurActif())
            <flux:callout variant="danger" icon="exclamation-triangle" class="mb-6">
                <flux:callout.heading>{{ __('Le planificateur ne tourne pas') }}</flux:callout.heading>
                <flux:callout.text>
                    {{ __('Alertes SLA, relances, archivage, statistiques, contrôles d\'intégrité et copies PDF/A sont arrêtés.') }}
                    <flux:link :href="route('admin.securite-audit', ['onglet' => 'systeme'])" wire:navigate>{{ __('Voir l\'état du système') }}</flux:link>
                </flux:callout.text>
            </flux:callout>
        @endif
        {{-- Prévient de l'expiration prochaine du mot de passe, puis confirme son renouvellement. --}}
        @if (($joursMotDePasse = auth()->user()?->joursAvantExpirationMotDePasse()) !== null)
            <flux:callout variant="warning" icon="key" class="mb-6">
                <flux:callout.text>
                    {{ trans_choice('Votre mot de passe expire dans :n jour.|Votre mot de passe expire dans :n jours.', $joursMotDePasse, ['n' => $joursMotDePasse]) }}
                    <flux:link :href="route('mot-de-passe.renouveler')">{{ __('Le renouveler maintenant') }}</flux:link>
                </flux:callout.text>
            </flux:callout>
        @endif
        @if (session('mot-de-passe-renouvele'))
            <flux:callout variant="success" icon="check-circle" class="mb-6">
                <flux:callout.text>{{ __('Mot de passe renouvelé.') }}</flux:callout.text>
            </flux:callout>
        @endif
        {{-- Contenu propre à la page : app.js en garde l'empreinte (sa forme, sans texte) pour le squelette du prochain passage. --}}
        <div data-contenu-page>
            {{ $slot }}
        </div>
    </flux:main>
</x-layouts::app.sidebar>
@endif
