@props(['apercu' => null, 'logo' => null])
<x-mail::layout>
{{-- Header --}}
<x-slot:header>
GEC · {{ __('Gestion électronique du courrier') }} · NSIA Assurances
</x-slot:header>

{{-- Body --}}
{{ $slot }}

{{-- Subcopy --}}
@isset($subcopy)
<x-slot:subcopy>
<x-mail::subcopy>
{{ $subcopy }}
</x-mail::subcopy>
</x-slot:subcopy>
@endisset

{{-- Footer --}}
<x-slot:footer>
<x-mail::footer>
{{ __('Message automatique envoyé par GEC, la plateforme de gestion du courrier de NSIA Assurances. Merci de ne pas répondre à cet e-mail.') }}
© {{ date('Y') }} NSIA Assurances
</x-mail::footer>
</x-slot:footer>
</x-mail::layout>
