{{-- Affiche un écran de chargement pleine page : logo au centre, arc qui tourne et page estompée. --}}
@persist('chargement-page')
    <div id="chargement-page" class="chargement-page est-visible" role="status" aria-live="polite">
        <div class="chargement-centre">
            <span class="chargement-arc" aria-hidden="true"></span>
            <img src="{{ asset('images/apercu/nsia-logo.png') }}" alt="" class="chargement-logo">
        </div>
        <span class="sr-only">{{ __('Chargement…') }}</span>
    </div>
@endpersist
