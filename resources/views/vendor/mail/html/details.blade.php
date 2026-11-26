@props(['lignes' => []])
<table class="details" width="100%" cellpadding="0" cellspacing="0" role="presentation">
@foreach ($lignes as $libelle => $valeur)
<tr>
<td class="details-libelle{{ $loop->last ? ' details-dernier' : '' }}" valign="top">{{ $libelle }}</td>
<td class="details-valeur{{ $loop->last ? ' details-dernier' : '' }}" valign="top">{{ $valeur }}</td>
</tr>
@endforeach
</table>
