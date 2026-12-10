{{-- Bandeau d'invitation aux notifications push, en haut de la page comme sur WhatsApp Web : visible tant que --}}
{{-- ce navigateur ne les a pas autorisées. Un clic sur le lien suffit ; la croix le masque jusqu'à la prochaine session. --}}
{{-- Si le navigateur ne montre pas sa fenêtre (demande « discrète ») ou a bloqué GEC, le bandeau explique où cliquer. --}}
<div x-data="gecPushBanniere()" x-show="visible" x-cloak x-transition.opacity
    class="mb-6 flex items-center gap-3 rounded-2xl border border-brand-accent-border bg-brand-accent-pale px-4 py-2 text-brand-text-primary"
    role="region" aria-label="{{ __('Notifications de bureau') }}">
    <div class="flex size-9 shrink-0 items-center justify-center rounded-xl bg-white text-brand-accent dark:bg-zinc-900">
        <flux:icon.bell-slash class="size-5" />
    </div>

    <div class="min-w-0 flex-1">
        {{-- Invitation, comme « Recevez des notifications… / Activer les notifications de bureau › ». --}}
        <div x-show="etat === 'proposition'">
            <p class="font-semibold leading-snug">{{ __('Recevez une alerte pour chaque nouveau courrier') }}</p>
            <button type="button" x-on:click="autoriser()" x-bind:disabled="enCours"
                class="mt-0.5 inline-flex cursor-pointer items-center gap-1 text-sm font-medium text-brand-accent underline-offset-2 hover:text-brand-accent-medium hover:underline disabled:cursor-wait">
                <span x-show="! enCours">{{ __('Activer les notifications sur cet ordinateur') }}</span>
                <span x-show="enCours" x-cloak class="inline-flex items-center gap-1.5"><flux:icon.loading variant="micro" />{{ __('Activation…') }}</span>
                <flux:icon.chevron-right variant="micro" x-show="! enCours" />
            </button>
        </div>

        {{-- Demande mise en attente par le navigateur, sans fenêtre. --}}
        <div x-show="etat === 'attente'" x-cloak>
            <p class="font-semibold leading-snug">{{ __('Le navigateur n\'a pas affiché sa demande') }}</p>
            <p class="mt-0.5 text-sm text-brand-text-secondary">{{ __('Cliquez sur la cloche barrée à droite de la barre d\'adresse (ou sur le cadenas à gauche), puis mettez « Notifications » sur « Autoriser ». Le bandeau disparaît tout seul.') }}</p>
            <button type="button" x-on:click="autoriser()" x-bind:disabled="enCours"
                class="mt-1 inline-flex cursor-pointer items-center gap-1 text-sm font-medium text-brand-accent underline-offset-2 hover:underline disabled:cursor-wait">
                {{ __('Redemander') }}<flux:icon.chevron-right variant="micro" />
            </button>
        </div>

        {{-- Notifications refusées pour GEC dans ce navigateur. --}}
        <div x-show="etat === 'bloque'" x-cloak>
            <p class="font-semibold leading-snug">{{ __('Les notifications de GEC sont bloquées') }}</p>
            <p class="mt-0.5 text-sm text-brand-text-secondary">{{ __('Cliquez sur le cadenas à gauche de l\'adresse, mettez « Notifications » sur « Autoriser », puis rechargez la page.') }}</p>
        </div>
    </div>

    <button type="button" x-on:click="plusTard()" class="shrink-0 cursor-pointer rounded-full p-1.5 text-zinc-500 hover:bg-white hover:text-zinc-800 dark:hover:bg-white/10 dark:hover:text-white"
        aria-label="{{ __('Masquer jusqu\'à la prochaine session') }}" title="{{ __('Masquer jusqu\'à la prochaine session') }}">
        <flux:icon.x-mark class="size-5" />
    </button>
</div>
