@props(['url'])
<tr style="background-color: #002146;">
<td class="header" style="background-color: #002146; padding: 24px 0; text-align: center;">
<a href="{{ $url }}" style="display: inline-block; text-decoration: none;">
@if (in_array(strtolower(trim(strip_tags((string) $slot))), ['', 'laravel', 'sapius'], true))
<img src="{{ asset('img/brand2026/logo-sapius-light.png') }}" alt="Sapius" style="max-width: 170px; height: auto; display: block; margin: 0 auto; border: 0;">
@else
{!! $slot !!}
@endif
</a>
</td>
</tr>
