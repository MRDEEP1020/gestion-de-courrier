{{-- Affiche une page d'erreur 403 qui explique ce qui se passe, au lieu de la page brute de Laravel. --}}
@php
    // Définit les erreurs partagées quand le middleware web est absent, pour que la barre latérale ne plante pas sur une erreur d'autorisation.
    if (! app('view')->shared('errors')) {
        \Illuminate\Support\Facades\View::share('errors', new \Illuminate\Support\ViewErrorBag);
    }
@endphp
{{-- Gère le visiteur non connecté, pour qui la barre latérale ne peut pas s'afficher. --}}
@guest
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head', ['title' => __('Accès refusé')])
    </head>
    <body class="flex min-h-screen items-center justify-center bg-brand-surface px-4 antialiased">
        <div class="flex max-w-md flex-col items-center gap-4 text-center">
            <flux:heading level="1" size="xl">{{ __('Vous n\'avez pas accès à cette page') }}</flux:heading>
            <flux:text>{{ __('Votre session a peut-être expiré. Reconnectez-vous pour continuer.') }}</flux:text>
            <flux:button variant="primary" :href="route('login')">{{ __('Se connecter') }}</flux:button>
        </div>
    </body>
</html>
@else
<x-layouts::app.sidebar :title="__('Accès refusé')">
    <flux:main class="bg-brand-surface dark:bg-zinc-800">
        <div class="mx-auto flex max-w-2xl flex-col items-center gap-6 px-4 py-16 text-center">
            <div class="flex size-16 items-center justify-center rounded-full bg-red-50 text-red-600 dark:bg-red-900/30 dark:text-red-400">
                <flux:icon.lock-closed class="size-8" />
            </div>

            <div class="space-y-2">
                <flux:heading level="1" size="xl">{{ __('Vous n\'avez pas accès à cette page') }}</flux:heading>
                <flux:text class="text-brand-text-secondary">
                    {{ $exception->getMessage() && $exception->getMessage() !== 'This action is unauthorized.'
                        ? $exception->getMessage()
                        : __('Cette ressource existe, mais votre compte n\'a pas les droits nécessaires pour la consulter.') }}
                </flux:text>
            </div>

            <div class="w-full rounded-2xl border border-brand-border bg-white p-4 text-left dark:border-zinc-800 dark:bg-zinc-900">
                <flux:text class="mb-2 font-medium text-zinc-700 dark:text-zinc-200">{{ __('Raisons possibles :') }}</flux:text>
                <ul class="space-y-1.5 text-sm text-brand-text-secondary">
                    <li class="flex items-start gap-2">
                        <flux:icon.shield-check class="mt-0.5 size-4 shrink-0" />
                        <span>{{ __('Le niveau de confidentialité de cet élément dépasse votre niveau d\'accès.') }}</span>
                    </li>
                    <li class="flex items-start gap-2">
                        <flux:icon.folder class="mt-0.5 size-4 shrink-0" />
                        <span>{{ __('Il est classé dans un dossier auquel vous n\'avez pas été rattaché.') }}</span>
                    </li>
                    <li class="flex items-start gap-2">
                        <flux:icon.building-office-2 class="mt-0.5 size-4 shrink-0" />
                        <span>{{ __('Il est hors du périmètre organisationnel qui vous a été assigné.') }}</span>
                    </li>
                    <li class="flex items-start gap-2">
                        <flux:icon.identification class="mt-0.5 size-4 shrink-0" />
                        <span>{{ __('Votre profil ne dispose pas du privilège nécessaire pour cette action.') }}</span>
                    </li>
                </ul>
            </div>

            <flux:text class="text-sm text-zinc-400">
                {{ __('Si vous pensez que c\'est une erreur, contactez un administrateur.') }}
            </flux:text>

            <flux:button variant="primary" icon="arrow-left" :href="route('dashboard')" wire:navigate>
                {{ __('Retour au tableau de bord') }}
            </flux:button>
        </div>
    </flux:main>
</x-layouts::app.sidebar>
@endguest
