@props(['url'])
@php
    $cleanSlot = strtolower(trim(strip_tags((string) $slot)));
    $showSapiusLogo = $cleanSlot === '' || $cleanSlot === 'laravel' || str_starts_with($cleanSlot, 'sapius');
@endphp
<tr style="background-color: #002146;">
<td class="header" style="background-color: #002146; padding: 24px 0; text-align: center;">
<a href="{{ $url }}" style="display: inline-block; text-decoration: none;">
@if ($showSapiusLogo)
<img src="{{ asset('img/brand2026/logo-sapius-light.png') }}" alt="Sapius" style="max-width: 170px; height: auto; display: block; margin: 0 auto; border: 0;">
@else
{!! $slot !!}
@endif
</a>
</td>
</tr>
