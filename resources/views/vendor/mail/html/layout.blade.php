@props(['apercu' => null])
<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Transitional//EN" "http://www.w3.org/TR/xhtml1/DTD/xhtml1-transitional.dtd">
<html xmlns="http://www.w3.org/1999/xhtml" lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
<title>{{ config('app.name') }}</title>
<meta name="viewport" content="width=device-width, initial-scale=1.0" />
<meta http-equiv="Content-Type" content="text/html; charset=UTF-8" />
<meta name="color-scheme" content="light">
<meta name="supported-color-schemes" content="light">
{{-- Police de GEC (Kumbh Sans) pour les messageries qui la chargent (Apple Mail, iPhone, Outlook Mac) ; --}}
{{-- les autres (Outlook Windows, Gmail) prennent Segoe UI ou Arial, jamais une police à empattements. --}}
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Kumbh+Sans:wght@400;600;700&display=swap" rel="stylesheet">
<!--[if mso]>
<style type="text/css">
body, table, td, p, a, h1, h2, span, strong, div { font-family: 'Segoe UI', Arial, sans-serif !important; }
</style>
<![endif]-->
<style>
@media only screen and (max-width: 620px) {
.content { width: 100% !important; }
.content-cell { padding: 26px 20px 22px !important; }
.header { padding: 14px 18px !important; }
.header-sous-titre { display: none !important; }
.details-libelle { width: 92px !important; padding-left: 12px !important; }
.details-valeur { padding-right: 12px !important; }
}
@media only screen and (max-width: 480px) {
.button { display: block !important; text-align: center !important; }
}
</style>
{!! $head ?? '' !!}
</head>
<body>
{{-- Phrase d'aperçu : invisible ici, affichée sous l'objet dans la liste des messages (Outlook, Gmail, téléphone). --}}
@if (filled($apercu))
<div class="apercu" style="display: none; font-size: 1px; line-height: 1px; max-height: 0; max-width: 0; opacity: 0; overflow: hidden; mso-hide: all;">{{ $apercu }}{!! str_repeat('&#847;&zwnj;&nbsp;', 60) !!}</div>
@endif

<table class="wrapper" width="100%" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td align="center">
<table class="content" width="600" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td class="carte">
<table width="100%" cellpadding="0" cellspacing="0" role="presentation">
{!! $header ?? '' !!}

<!-- Email Body -->
<tr>
<td class="content-cell">
{!! Illuminate\Mail\Markdown::parse($slot) !!}

{!! $subcopy ?? '' !!}
</td>
</tr>
</table>
</td>
</tr>

{!! $footer ?? '' !!}
</table>
</td>
</tr>
</table>
</body>
</html>
