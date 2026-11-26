@props([
    'url',
    'color' => 'primary',
    'align' => 'center',
])
{{-- Bouton « blindé » : la couleur est sur la cellule ET sur le lien (bordures épaisses), pour qu'Outlook Windows l'affiche aussi. --}}
<table class="action" align="{{ $align }}" width="100%" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td align="{{ $align }}">
<table border="0" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td class="button-cell button-cell-{{ $color }}" align="center">
<a href="{{ $url }}" class="button button-{{ $color }}" target="_blank" rel="noopener">{!! $slot !!}</a>
</td>
</tr>
</table>
</td>
</tr>
</table>
