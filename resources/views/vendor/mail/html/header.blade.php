@props(['logo' => null])
<tr>
<td class="header" bgcolor="#15296B">
<table width="100%" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td class="header-logo" align="left" valign="middle">
<img src="{{ $logo ?: asset('images/nsia-logo-hd.png') }}" class="logo" alt="NSIA Assurances" width="106" height="52">
</td>
<td class="header-titre" align="right" valign="middle">
GEC<br><span class="header-sous-titre">{{ __('Gestion électronique du courrier') }}</span>
</td>
</tr>
</table>
</td>
</tr>
<tr>
<td class="header-filet" height="4" bgcolor="#D4A72C">&nbsp;</td>
</tr>
