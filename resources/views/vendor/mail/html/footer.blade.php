@php
    $visual = app(\App\Services\Communications\EmailHtmlRendererService::class)->getSharedVisualSettings();
    $primary = $visual->primary_color ?: '#101E33';
    $accent = $visual->accent_color ?: '#FF6B52';
@endphp
<tr style="background-color: {{ $primary }}; background-image: linear-gradient(180deg, {{ $primary }} 0%, #0B1524 100%);">
<td style="background-color: {{ $primary }}; background-image: linear-gradient(180deg, {{ $primary }} 0%, #0B1524 100%); padding: 22px 28px; text-align: center;">
<div style="color: {{ $accent }}; font-family: monospace; font-size: 12px; letter-spacing: 6px; font-weight: 700; margin-bottom: 8px;">+ + + +</div>
<div style="font-size: 12px; font-weight: 700; color: #FFFFFF; margin-bottom: 6px;">“Tu formación, nuestra pasión”</div>
<table class="footer" align="center" width="100%" cellpadding="0" cellspacing="0" role="presentation" style="margin: 0 auto; width: 100%; text-align: center;">
<tr>
<td align="center" style="padding: 4px 0 0 0; color: #CBD5E1; font-size: 12px; line-height: 1.5; text-align: center;">
{{ Illuminate\Mail\Markdown::parse($slot) }}
</td>
</tr>
</table>
</td>
</tr>
