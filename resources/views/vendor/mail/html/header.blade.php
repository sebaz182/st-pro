@props(['url'])
@php($business = \App\Models\BusinessProfile::current())
@php($logo = $business->logoRasterUrl(true))
<tr>
<td class="header">
<a href="{{ $url }}" style="display: inline-block;">
@if ($logo)
<img src="{{ $logo }}" alt="{{ $business->name }}" style="height: auto; width: auto; max-height: 60px; max-width: 220px;">
@else
{!! $slot !!}
@endif
</a>
</td>
</tr>
