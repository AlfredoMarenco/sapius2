@php
    $visual = app(\App\Services\Communications\EmailHtmlRendererService::class)->getSharedVisualSettings();
    $primary = $visual->primary_color ?: '#101E33';
    $accent = $visual->accent_color ?: '#FF6B52';
    $bg = $visual->background_color ?: '#F4F6FA';
    $surface = $visual->surface_color ?: '#FFFFFF';
    $text = $visual->text_color ?: '#1E293B';
    $bannerRaw = trim((string) ($visual->banner_image_url ?? ''));
    $bannerUrl = $bannerRaw !== ''
        ? (str_starts_with($bannerRaw, 'http://') || str_starts_with($bannerRaw, 'https://')
            ? $bannerRaw
            : rtrim((string) config('app.url', ''), '/').'/'.ltrim($bannerRaw, '/'))
        : null;
@endphp
<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Transitional//EN" "http://www.w3.org/TR/xhtml1/DTD/xhtml1-transitional.dtd">
<html xmlns="http://www.w3.org/1999/xhtml" lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
<title>{{ config('app.name') }}</title>
<meta name="viewport" content="width=device-width, initial-scale=1.0" />
<meta http-equiv="Content-Type" content="text/html; charset=UTF-8" />
<meta name="color-scheme" content="light">
<meta name="supported-color-schemes" content="light">
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;600;700;800&display=swap" rel="stylesheet">
<style>
@media only screen and (max-width: 620px) {
.inner-body {
width: 100% !important;
}

.sapius-card {
width: 100% !important;
border-radius: 16px !important;
}

.sapius-plus-col {
display: none !important;
}

.footer {
width: 100% !important;
}
}

@media only screen and (max-width: 500px) {
.button {
width: 100% !important;
}
}
</style>
{!! $head ?? '' !!}
</head>
<body style="margin:0;padding:0;background-color:{{ $bg }};color:{{ $text }};">

<table class="wrapper" width="100%" cellpadding="0" cellspacing="0" role="presentation" style="background-color:{{ $bg }};background-image:linear-gradient(135deg, #E6F0FF 0%, {{ $bg }} 50%, #FFEAE2 100%);width:100%;">
<tr>
<td align="center" style="padding:28px 12px;">
<table class="sapius-card" width="600" cellpadding="0" cellspacing="0" role="presentation" style="width:100%;max-width:600px;background-color:{{ $surface }};border-radius:20px;overflow:hidden;border:1px solid #FFD4C8;box-shadow:0 14px 34px -14px rgba(16,30,51,0.14);">
@if($visual->show_accent_bar)
<tr>
<td style="height:5px;background-color:{{ $accent }};background-image:linear-gradient(90deg, {{ $accent }} 0%, #FF8E75 55%, #CFE4FF 100%);font-size:0;line-height:0;">&nbsp;</td>
</tr>
@endif

{!! $header ?? '' !!}

@if($bannerUrl)
<tr>
<td style="padding:0;"><img src="{{ $bannerUrl }}" alt="Sapius" style="width:100%;max-width:600px;height:auto;display:block;border:0;"></td>
</tr>
@endif

<tr>
<td style="height:6px;background-color:#FFF4F0;background-image:linear-gradient(90deg, #CFE4FF 0%, #FFF7F4 50%, #FFD9CE 100%);font-size:0;line-height:0;">&nbsp;</td>
</tr>

<!-- Email Body -->
<tr>
<td class="body" width="100%" cellpadding="0" cellspacing="0" style="background-color:{{ $surface }};border:hidden !important;">
<table class="inner-body" align="center" width="600" cellpadding="0" cellspacing="0" role="presentation" style="width:100%;max-width:600px;background-color:{{ $surface }};">
<!-- Body content -->
<tr>
<td class="content-cell" style="padding:28px;color:{{ $text }};">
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
