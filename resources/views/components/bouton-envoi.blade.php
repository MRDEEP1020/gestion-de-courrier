@props([
    // Texte affiché pendant l'envoi, après la roue.
    'chargement' => null,
    // Icône après le texte au repos (nom heroicons), facultative.
    'iconeFin' => null,
])

{{-- Bouton d'envoi d'un formulaire classique (non Livewire) : texte au repos, puis roue + texte de chargement --}}
{{-- dès l'envoi, sans changer de couleur (resources/js/envoi.js pose data-envoi sur le formulaire, app.css fait le reste). --}}
{{-- Pas d'attribut disabled : Flux masquerait alors le texte et estomperait le bouton. --}}
<flux:button type="submit" :variant="$attributes->get('variant', 'primary')" {{ $attributes->except('variant')->merge(['data-bouton-envoi' => '']) }}>
    <span data-etat-repos class="inline-flex items-center gap-2">
        {{ $slot }}
        @if ($iconeFin)
            <flux:icon :icon="$iconeFin" variant="micro" />
        @endif
    </span>
    <span data-etat-envoi class="items-center gap-2" aria-live="polite">
        <flux:icon.loading variant="micro" />
        {{ $chargement ?? __('Envoi en cours…') }}
    </span>
</flux:button>
