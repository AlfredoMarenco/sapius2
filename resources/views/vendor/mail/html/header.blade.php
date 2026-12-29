@props(['url'])
@php
    $visual = app(\App\Services\Communications\EmailHtmlRendererService::class)->getSharedVisualSettings();
    $primary = $visual->primary_color ?: '#101E33';
    $accent = $visual->accent_color ?: '#FF6B52';
    $cleanSlot = strtolower(trim(strip_tags((string) $slot)));
    $showSapiusLogo = $cleanSlot === '' || $cleanSlot === 'laravel' || str_starts_with($cleanSlot, 'sapius');
    $logoRaw = trim((string) ($visual->logo_url ?? ''));
    $logoUrl = $logoRaw !== ''
        ? (str_starts_with($logoRaw, 'http://') || str_starts_with($logoRaw, 'https://')
            ? $logoRaw
            : rtrim((string) config('app.url', ''), '/').'/'.ltrim($logoRaw, '/'))
        : asset('img/brand2026/logo-sapius-light.png');
@endphp
<tr style="background-color: {{ $primary }}; background-image: linear-gradient(135deg, {{ $primary }} 0%, #192B47 100%);">
<td class="header" style="background-color: {{ $primary }}; background-image: linear-gradient(135deg, {{ $primary }} 0%, #192B47 100%); padding: 24px 28px; text-align: center;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
<tr>
<td class="sapius-plus-col" width="64" align="left" valign="middle">
<div style="color: {{ $accent }}; opacity: 0.65; font-family: monospace; font-size: 11px; line-height: 1.25; letter-spacing: 5px; font-weight: 700;">+ + +<br>+ + +</div>
</td>
<td align="center" valign="middle">
<a href="{{ $url }}" style="display: inline-block; text-decoration: none;">
@if ($showSapiusLogo)
<img src="{{ $logoUrl }}" alt="{{ $visual->header_title ?: 'Sapius' }}" style="max-height: 42px; max-width: 180px; width: auto; height: auto; display: block; margin: 0 auto; border: 0;">
@else
{!! $slot !!}
@endif
</a>
@if(trim((string) ($visual->header_subtitle ?? '')) !== '')
<p style="margin: 6px 0 0 0; font-size: 13px; color: #CFE4FF; line-height: 1.4; text-align: center;">{{ $visual->header_subtitle }}</p>
@endif
@if($visual->show_header_badge && trim((string) ($visual->header_badge_text ?? '')) !== '')
<div style="margin-top: 10px;"><span style="display: inline-block; padding: 4px 14px; border-radius: 999px; background-color: {{ $accent }}; color: #FFFFFF; font-size: 11px; font-weight: 700; letter-spacing: 0.4px; text-transform: uppercase;">{{ $visual->header_badge_text }}</span></div>
@endif
</td>
<td class="sapius-plus-col" width="64" align="right" valign="middle">
<div style="color: {{ $accent }}; opacity: 0.65; font-family: monospace; font-size: 11px; line-height: 1.25; letter-spacing: 5px; font-weight: 700;">+ + +<br>+ + +</div>
</td>
</tr>
</table>
</td>
</tr>
