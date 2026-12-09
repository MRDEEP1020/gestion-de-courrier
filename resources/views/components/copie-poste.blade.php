{{-- Copie des dossiers et fichiers de la personne sur son ordinateur (resources/js/copie-poste.js). --}}
{{-- « banniere » : invitation en haut des pages tant qu'aucun dossier n'est choisi ou que l'autorisation manque. --}}
@props(['banniere' => false])

@if (config('services.copie_poste.active'))
    @if ($banniere)
        <div x-data="copiePoste" x-show="! masque && (etat === 'absent' || etat === 'permission')" x-cloak wire:ignore
            class="mb-6 flex flex-wrap items-center gap-3 rounded-2xl border border-brand-border bg-white px-4 py-3 dark:border-zinc-800 dark:bg-zinc-900"
            role="region" aria-label="{{ __('Mes fichiers sur cet ordinateur') }}">
            <flux:icon.folder-arrow-down class="size-6 shrink-0 text-brand-accent" />
            <p class="min-w-0 flex-1 basis-60 text-sm">
                <span x-show="etat === 'absent'">{{ __('Gardez vos dossiers et les fichiers que vous ajoutez aussi sur cet ordinateur.') }}</span>
                <span x-show="etat === 'permission'">{{ __('Le navigateur demande de réautoriser le dossier de vos fichiers.') }}</span>
            </p>
            <flux:button size="sm" variant="primary" x-show="etat === 'absent'" x-on:click="choisir()" x-bind:disabled="enCours">{{ __('Choisir où garder mes fichiers') }}</flux:button>
            <flux:button size="sm" variant="primary" x-show="etat === 'permission'" x-on:click="autoriser()" x-bind:disabled="enCours">{{ __('Autoriser') }}</flux:button>
            <flux:button size="sm" variant="ghost" x-on:click="plusTard()">{{ __('Plus tard') }}</flux:button>
        </div>
    @else
        <div x-data="copiePoste" wire:ignore class="mt-8 rounded-2xl border border-brand-border p-5 dark:border-zinc-800">
            <flux:heading size="lg">{{ __('Mes fichiers sur cet ordinateur') }}</flux:heading>
            <flux:text class="mt-1 text-sm">{{ __('GEC crée sur votre ordinateur vos dossiers de classement et y copie les documents que vous ajoutez vous-même. Les copies ne sont pas chiffrées : elles sont protégées par votre session Windows.') }}</flux:text>

            <p x-show="etat === 'indisponible'" x-cloak class="mt-4 text-sm">{{ __('Disponible avec Chrome ou Edge sur ordinateur, quand GEC est ouvert en https.') }}</p>

            <div x-show="etat === 'absent'" x-cloak class="mt-4">
                <flux:button variant="primary" icon="folder-plus" x-on:click="choisir()" x-bind:disabled="enCours">{{ __('Choisir où garder mes fichiers') }}</flux:button>
            </div>

            <div x-show="etat === 'permission' || etat === 'pret'" x-cloak class="mt-4 space-y-3">
                <p class="text-sm">{{ __('Dossier :') }} <strong x-text="nom"></strong></p>
                <p x-show="bilan" class="text-sm text-brand-text-secondary">
                    {{ __('Dernière mise à jour :') }}
                    <span x-text="bilan?.ecrits"></span> {{ __('copié(s)') }},
                    <span x-text="bilan?.deplaces"></span> {{ __('déplacé(s)') }},
                    <span x-text="bilan?.inchanges"></span> {{ __('déjà à jour') }}<span x-show="bilan?.erreurs">, <span x-text="bilan?.erreurs"></span> {{ __('en échec') }}</span>.
                </p>
                <div class="flex flex-wrap gap-2">
                    <flux:button variant="primary" x-show="etat === 'permission'" x-on:click="autoriser()" x-bind:disabled="enCours">{{ __('Autoriser') }}</flux:button>
                    <flux:button variant="primary" icon="arrow-path" x-show="etat === 'pret'" x-on:click="maintenant()" x-bind:disabled="enCours">{{ __('Mettre à jour maintenant') }}</flux:button>
                    <flux:button variant="outline" x-on:click="choisir()" x-bind:disabled="enCours">{{ __('Changer de dossier') }}</flux:button>
                    <flux:button variant="ghost" x-on:click="arreter()" x-bind:disabled="enCours">{{ __('Arrêter la copie') }}</flux:button>
                </div>
            </div>

            <p x-show="enCours" x-cloak class="mt-3 text-sm">{{ __('Copie en cours…') }}</p>
            <p x-show="erreur" x-cloak class="mt-3 text-sm text-brand-danger">{{ __('La copie a échoué. Choisissez de nouveau le dossier, puis réessayez.') }}</p>
        </div>
    @endif
@endif
