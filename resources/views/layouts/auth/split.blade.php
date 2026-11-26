{{-- Affiche la page de connexion en deux parties, avec le panneau de la marque. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-dvh bg-white antialiased dark:bg-zinc-900">
        <x-chargement-page />
        <div class="flex min-h-dvh">
            {{-- Affiche le panneau de marque sur ordinateur, avec des couleurs en dur. --}}
            <aside class="relative isolate hidden w-[56%] shrink-0 overflow-hidden lg:sticky lg:top-0 lg:flex lg:h-dvh xl:w-[58%]">
                <div aria-hidden="true" class="pointer-events-none absolute inset-0 -z-10 bg-linear-to-br from-brand-sidebar-bg-from via-brand-navy-dark to-brand-sidebar-bg-to">
                    <div class="absolute inset-0 bg-cover bg-center opacity-70" style="background-image: url('{{ asset('images/nsia/sidebar-background.jpeg') }}')"></div>
                    <div class="absolute -top-16 -right-24 h-[70%] w-[55%] bg-cover bg-top-left opacity-30 mix-blend-screen" style="background-image: url('{{ asset('images/nsia/abstract-curves.jpeg') }}'); mask-image: radial-gradient(ellipse 95% 95% at 100% 0%, #000 30%, transparent 75%); -webkit-mask-image: radial-gradient(ellipse 95% 95% at 100% 0%, #000 30%, transparent 75%)"></div>
                    <div class="absolute inset-x-0 top-[38%] h-[45%] bg-cover bg-center opacity-35 mix-blend-screen" style="background-image: url('{{ asset('images/nsia/gold-light-trails.jpeg') }}'); mask-image: linear-gradient(to bottom, transparent, #000 30%, #000 70%, transparent); -webkit-mask-image: linear-gradient(to bottom, transparent, #000 30%, #000 70%, transparent)"></div>
                </div>

                {{-- Place ce calque avant le contenu pour que le contenu se peigne par-dessus. --}}
                <img src="{{ asset('images/nsia/building-real.jpg') }}" alt="" class="pointer-events-none absolute right-[3%] bottom-0 h-[45%] w-auto max-w-none mix-blend-lighten xl:h-[64%] 2xl:h-[72%]" style="mask-image: linear-gradient(to right, transparent, #000 30%); -webkit-mask-image: linear-gradient(to right, transparent, #000 30%)">

                <div class="relative flex h-full w-full flex-col px-10 pt-10 pb-8 xl:px-14">
                    <div class="flex items-center gap-4">
                        <img src="{{ asset('images/apercu/nsia-logo.png') }}" alt="NSIA Assurances" class="h-10 w-auto" style="clip-path: inset(2.5% 2% 12% 1.5% round 0.375rem)">
                        <span class="h-8 w-px bg-white/20"></span>
                        <div class="leading-tight">
                            <p class="text-sm font-semibold tracking-[0.2em] text-white">{{ config('app.name', 'GEC') }}</p>
                            <p class="text-xs text-white/60">{{ __('Gestion Électronique du Courrier') }}</p>
                        </div>
                    </div>

                    <div class="mt-14 max-w-108 xl:mt-16">
                        <p class="flex items-center gap-3 text-xs font-semibold tracking-[0.25em] text-brand-blue uppercase">
                            <span class="h-px w-8 bg-brand-blue"></span>
                            {{ __('Espace collaborateurs') }}
                        </p>
                        <p class="mt-5 text-4xl leading-tight font-semibold tracking-tight text-white">
                            {{ __('Chaque courrier suivi,') }}<br>
                            <span class="text-brand-blue">{{ __('du premier au dernier jour.') }}</span>
                        </p>
                        <p class="mt-5 hidden leading-relaxed text-white/70 xl:block">
                            {{ __('Enregistrement, acheminement, traitement et archivage : un circuit unique, traçable et sécurisé pour tout le courrier de NSIA Assurances.') }}
                        </p>
                        <ul class="mt-8 flex flex-wrap gap-2.5">
                            <li class="inline-flex items-center gap-2 rounded-full border border-white/15 bg-white/[0.07] px-3.5 py-1.5 text-sm text-white/90 backdrop-blur-sm">
                                <flux:icon.document-check class="size-4 text-brand-blue" />
                                {{ __('Traçabilité complète') }}
                            </li>
                            <li class="inline-flex items-center gap-2 rounded-full border border-white/15 bg-white/[0.07] px-3.5 py-1.5 text-sm text-white/90 backdrop-blur-sm">
                                <flux:icon.clock class="size-4 text-brand-blue" />
                                {{ __('Délais maîtrisés') }}
                            </li>
                            <li class="inline-flex items-center gap-2 rounded-full border border-white/15 bg-white/[0.07] px-3.5 py-1.5 text-sm text-white/90 backdrop-blur-sm">
                                <flux:icon.shield-check class="size-4 text-brand-blue" />
                                {{ __('Accès sécurisé') }}
                            </li>
                        </ul>
                    </div>

                    <div class="flex-1"></div>

                    <div class="mt-4">
                        <p class="text-sm font-light text-brand-blue italic">{{ __('Protéger aujourd\'hui, bâtir demain.') }}</p>
                        <div class="mt-2 h-px w-10 bg-brand-blue/60"></div>
                    </div>
                </div>
            </aside>

            <div class="flex min-h-dvh min-w-0 flex-1 flex-col">
                {{-- Affiche le bandeau de marque sur mobile et tablette, à la place du panneau. --}}
                {{-- Retire l'immeuble sur petit écran, où le texte blanc serait illisible. --}}
                <header class="relative isolate overflow-hidden px-6 pt-8 pb-16 sm:px-10 lg:hidden">
                    <div aria-hidden="true" class="pointer-events-none absolute inset-0 -z-10 bg-linear-to-br from-brand-sidebar-bg-from to-brand-sidebar-bg-to">
                        <div class="absolute -top-10 -right-16 h-72 w-56 bg-cover bg-top-left opacity-35 mix-blend-screen" style="background-image: url('{{ asset('images/nsia/abstract-curves.jpeg') }}'); mask-image: radial-gradient(ellipse 95% 95% at 100% 0%, #000 30%, transparent 75%); -webkit-mask-image: radial-gradient(ellipse 95% 95% at 100% 0%, #000 30%, transparent 75%)"></div>
                        <div class="absolute inset-x-0 bottom-0 h-28 bg-cover bg-center opacity-40 mix-blend-screen" style="background-image: url('{{ asset('images/nsia/gold-light-trails.jpeg') }}'); mask-image: linear-gradient(to bottom, transparent, #000 55%); -webkit-mask-image: linear-gradient(to bottom, transparent, #000 55%)"></div>
                    </div>
                    <img src="{{ asset('images/apercu/nsia-logo.png') }}" alt="NSIA Assurances" class="h-9 w-auto" style="clip-path: inset(2.5% 2% 12% 1.5% round 0.375rem)">
                    <p class="mt-6 text-2xl leading-tight font-semibold text-white">
                        {{ __('Chaque courrier suivi,') }}<br>
                        <span class="text-brand-blue">{{ __('du premier au dernier jour.') }}</span>
                    </p>
                </header>

                {{-- Recouvre le bas du bandeau d'une feuille blanche sur mobile, simple colonne sur ordinateur. --}}
                <main class="relative -mt-8 flex flex-1 flex-col rounded-t-4xl bg-white lg:mt-0 lg:rounded-none dark:bg-zinc-900">
                    <div class="flex flex-1 items-start justify-center px-6 pt-10 pb-8 sm:px-10 lg:items-center lg:px-10 lg:py-8 xl:px-16">
                        <div class="w-full max-w-md">
                            {{ $slot }}
                        </div>
                    </div>

                    <footer class="flex flex-wrap items-center justify-center gap-x-6 gap-y-1 px-6 pb-6 text-xs text-zinc-500 sm:px-10 lg:px-10 xl:justify-between xl:px-16 dark:text-zinc-400">
                        <span class="whitespace-nowrap">&copy; {{ now()->year }} NSIA Assurances</span>
                        <span class="inline-flex items-center gap-1.5 whitespace-nowrap">
                            <flux:icon.lock-closed class="size-3.5" />
                            {{ __('Accès réservé au personnel autorisé') }}
                        </span>
                    </footer>
                </main>
            </div>
        </div>

        @persist('toast')
            <flux:toast.group position="top end">
                <flux:toast />
            </flux:toast.group>
        @endpersist

        @fluxScripts(['nonce' => Vite::cspNonce()])
    </body>
</html>
