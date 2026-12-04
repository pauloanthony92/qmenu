@props(['url'])
{{-- Faixa petróleo com o logótipo (PNG: o SVG não aparece no Gmail nem no Outlook). --}}
<tr>
<td class="header-cell">
<a href="{{ $url }}" style="display: inline-block;">
<img src="{{ rtrim(config('app.url'), '/') }}/images/qmenu-logo-email.png" class="logo" width="116" height="34" alt="QMenu">
</a>
</td>
</tr>
