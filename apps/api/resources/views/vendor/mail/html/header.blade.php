@props(['url'])
<tr>
<td class="header">
<a href="{{ rtrim((string) config('services.frontend_url'), '/') }}" style="display: inline-block;">
<img src="{{ rtrim((string) config('services.frontend_url'), '/') }}/icons/icon-192.png" width="48" height="48" alt="" style="width: 48px; height: 48px; vertical-align: middle; border: 0;">
<span style="vertical-align: middle; padding-left: 8px;">FaveSpace</span>
</a>
</td>
</tr>
