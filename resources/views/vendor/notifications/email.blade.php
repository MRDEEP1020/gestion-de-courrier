{{-- Gabarit de tous les e-mails de GEC (refait le 2026-11-26) : bandeau NSIA, étiquette, salutation, message, fiche de détails, --}}
{{-- bouton, signature. Les éléments en plus (étiquette, aperçu, détails, note) viennent de App\Notifications\Messages\MessageGec. --}}
{{-- Rien n'est indenté : dans un e-mail Markdown, une ligne décalée de 4 espaces deviendrait un bloc de code. --}}
<x-mail::message :apercu="$apercu ?? null" :logo="\App\Notifications\Messages\MessageGec::logo($message ?? null)">
@isset($etiquette)
<x-mail::etiquette :ton="$ton ?? 'info'">{{ $etiquette }}</x-mail::etiquette>
@endisset

# {{ $greeting ?? __('Bonjour,') }}

{{-- Intro Lines --}}
@foreach ($introLines as $line)
{{ $line }}

@endforeach

@if (! empty($details))
<x-mail::details :lignes="$details" />
@endif

{{-- Action Button --}}
@isset($actionText)
<?php
    $color = match ($level) {
        'success', 'error' => $level,
        default => 'primary',
    };
?>
<x-mail::button :url="$actionUrl" :color="$color">
{{ $actionText }}
</x-mail::button>
@endisset

@isset($note)
<x-mail::note>{{ $note }}</x-mail::note>
@endisset

{{-- Outro Lines --}}
@foreach ($outroLines as $line)
{{ $line }}

@endforeach

{{-- Salutation --}}
@if (! empty($salutation))
{{ $salutation }}
@else
<x-mail::signature />
@endif

{{-- Subcopy --}}
@isset($actionText)
<x-slot:subcopy>
@lang(
    'Si le bouton « :actionText » ne fonctionne pas, copiez et collez l\'adresse ci-dessous dans votre navigateur :',
    [
        'actionText' => $actionText,
    ]
) <span class="break-all">[{{ $displayableActionUrl }}]({{ $actionUrl }})</span>
</x-slot:subcopy>
@endisset
</x-mail::message>
