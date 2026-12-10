{{-- Affiche la page de connexion en deux parties. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-dvh bg-white antialiased dark:bg-zinc-900">
        <x-chargement-page />
        {{-- Page de connexion du modèle TailAdmin : formulaire à gauche, panneau bleu nuit quadrillé à droite. --}}
        <div class="flex min-h-dvh">
            <div class="flex min-h-dvh min-w-0 flex-1 flex-col">
                <header class="flex items-center gap-3 px-6 pt-6 sm:px-10 lg:hidden">
                    <img src="{{ asset('images/nsia-logo-hd.png') }}" alt="NSIA Assurances" class="h-12 w-auto">
                    <span class="text-lg font-semibold text-brand-text-primary">{{ config('app.name', 'GEC') }}</span>
                </header>

                <main class="flex flex-1 flex-col">
                    <div class="flex flex-1 items-center justify-center px-6 py-10 sm:px-10">
                        <div class="w-full max-w-md">
                            {{ $slot }}
                        </div>
                    </div>

                    <footer class="flex flex-wrap items-center justify-center gap-x-6 gap-y-1 px-6 pb-6 text-xs text-zinc-500 dark:text-zinc-400">
                        <span class="whitespace-nowrap">&copy; {{ now()->year }} NSIA Assurances</span>
                        <span class="inline-flex items-center gap-1.5 whitespace-nowrap">
                            <flux:icon.lock-closed class="size-3.5" />
                            {{ __('Accès réservé au personnel autorisé') }}
                        </span>
                    </footer>
                </main>
            </div>

            <aside class="relative isolate hidden w-1/2 shrink-0 items-center justify-center overflow-hidden bg-brand-950 lg:sticky lg:top-0 lg:flex lg:h-dvh dark:bg-white/5">
                <img src="{{ asset('images/grille.svg') }}" alt="" class="pointer-events-none absolute top-0 right-0 -z-10 w-full max-w-112.5">
                <img src="{{ asset('images/grille.svg') }}" alt="" class="pointer-events-none absolute bottom-0 left-0 -z-10 w-full max-w-112.5 rotate-180">

                <div class="flex max-w-sm flex-col items-center px-8 text-center">
                    {{-- Logo complet NSIA, sur son propre fond bleu : un liseré le détache du panneau. --}}
                    <img src="{{ asset('images/nsia-logo-hd.png') }}" alt="NSIA Assurances" class="h-28 w-auto rounded-2xl ring-1 ring-white/20">
                    <span class="mt-6 text-3xl font-semibold text-white">{{ config('app.name', 'GEC') }}</span>
                    <p class="mt-2 text-lg text-white/90">{{ __('Gestion Électronique du Courrier') }}</p>
                    <p class="mt-3 leading-relaxed text-white/60">
                        {{ __('Enregistrement, acheminement, traitement et archivage : un circuit unique, traçable et sécurisé pour tout le courrier de NSIA Assurances.') }}
                    </p>
                </div>
            </aside>
        </div>

        @persist('toast')
            <flux:toast.group position="top end">
                <flux:toast />
            </flux:toast.group>
        @endpersist

        @fluxScripts(['nonce' => Vite::cspNonce()])
    </body>
</html>
