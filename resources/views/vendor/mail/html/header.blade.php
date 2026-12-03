@props(['url'])
{{-- The brand on the pitch green. The logo is a picture some apps hide, so the name is text. --}}
<tr>
<td class="header">
<table class="brand" align="center" width="570" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td class="brand-cell">
<a href="{{ $url }}">
<img src="{{ rtrim((string) config('app.url'), '/') }}/icon-192.png" class="logo" width="36" height="36" alt=""><span class="brand-name">{{ trim($slot) }}</span>
</a>
</td>
</tr>
</table>
</td>
</tr>
