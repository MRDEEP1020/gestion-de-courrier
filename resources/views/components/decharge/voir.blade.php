{{-- Ouvre la décharge signée sur sa propre page, dans un nouvel onglet, comme le PDF d'un rapport. --}}
@props(['transfert', 'taille' => 'sm', 'variante' => 'outline'])
<flux:button :size="$taille" :variant="$variante" icon="eye" :href="route('transferts.decharge.page', $transfert)" target="_blank">{{ __('Voir la décharge') }}</flux:button>
