{{-- Police de GEC (Kumbh Sans) dans les PDF, comme dans l'application et les e-mails (demande du 2026-11-26). --}}
{{-- À inclure dans le <style> de chaque PDF. dompdf ne lit que le TTF (resources/fonts, licence libre OFL) et ne connaît --}}
{{-- que « normal » et « gras » ; l'italique, absent de Kumbh Sans, reprend les mêmes fichiers. --}}
{{-- Chemin disque avec des « / » : dompdf refuse l'écriture file:///C:/… sous Windows. Cache des polices : storage/fonts. --}}
@php
    $dossierPolice = str_replace('\\', '/', resource_path('fonts/kumbh-sans'));
@endphp
@foreach (['normal' => 'Regular', 'bold' => 'Bold'] as $graisse => $fichier)
@foreach (['normal', 'italic'] as $style)
@font-face { font-family: 'Kumbh Sans'; font-weight: {{ $graisse }}; font-style: {{ $style }}; src: url("{{ $dossierPolice }}/KumbhSans-{{ $fichier }}.ttf") format("truetype"); }
@endforeach
@endforeach
