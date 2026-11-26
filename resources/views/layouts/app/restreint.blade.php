{{-- Mise en page de l'accès limité à un courrier (lien d'e-mail ou de push ouvert sans être connecté) : --}}
{{-- pas de menu, de recherche ni de cloche ; seulement la fiche du courrier et « Se connecter à GEC ». --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
    @include('partials.head')
</head>

<body class="min-h-screen bg-brand-surface dark:bg-zinc-800">
    <x-chargement-page />

    <header class="sticky top-0 z-30 bg-brand-navy text-white shadow-sm">
        <div class="mx-auto flex max-w-7xl flex-wrap items-center justify-between gap-3 px-4 py-3 lg:px-8">
            <div class="flex min-w-0 items-center gap-3">
                <x-app-logo-icon class="size-9" />
                <div class="min-w-0">
                    <div class="font-semibold leading-tight">{{ config('app.name', 'GEC') }}</div>
                    <div class="text-xs text-white/70">{{ __('Accès limité à ce courrier') }}</div>
                </div>
            </div>

            <div class="flex items-center gap-3">
                <span class="hidden text-sm text-white/80 sm:inline">{{ auth()->user()?->name }}</span>
                {{-- Termine l'accès limité et ouvre la connexion normale, qui ramène ensuite à ce courrier. --}}
                <form method="POST" action="{{ route('acces.quitter') }}">
                    @csrf
                    <x-bouton-envoi size="sm" icone-fin="arrow-right" :chargement="__('Ouverture…')">{{ __('Se connecter à GEC') }}</x-bouton-envoi>
                </form>
            </div>
        </div>
    </header>

    <main class="mx-auto max-w-7xl px-4 py-6 lg:px-8">
        <flux:callout icon="lock-closed" class="mb-6">
            <flux:callout.heading>{{ __('Vous consultez ce courrier depuis le lien reçu par e-mail') }}</flux:callout.heading>
            <flux:callout.text>{{ __('Vous pouvez le lire, l\'accepter ou le refuser, confirmer la remise de l\'original, signer la décharge et l\'affecter. Pour le reste de GEC, connectez-vous.') }}</flux:callout.text>
        </flux:callout>

        {{-- Rappelle pourquoi une autre page a ramené ici. --}}
        @if (session('status'))
            <flux:callout variant="warning" icon="information-circle" class="mb-6">
                <flux:callout.text>{{ session('status') }}</flux:callout.text>
            </flux:callout>
        @endif

        {{ $slot }}
    </main>

    @persist('toast')
        <flux:toast.group position="top end">
            <flux:toast />
        </flux:toast.group>
    @endpersist

    @fluxScripts(['nonce' => Vite::cspNonce()])
</body>

</html>
