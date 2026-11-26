@props(['lignes' => []])
@foreach ($lignes as $libelle => $valeur)
{{ $libelle }} : {{ $valeur }}
@endforeach
