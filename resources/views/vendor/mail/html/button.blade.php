@props([
    'url',
    'color' => 'primary',
    'align' => 'center',
])
@php($brand = $color === 'primary' ? \App\Support\BrandColor::mailButton(\App\Models\BusinessProfile::current()->brand_color) : null)
<table class="action" align="{{ $align }}" width="100%" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td align="{{ $align }}">
<table width="100%" border="0" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td align="{{ $align }}">
<table border="0" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td>
<a href="{{ $url }}" class="button button-{{ $color }}" target="_blank" rel="noopener"@if ($brand) style="background-color: {{ $brand['background'] }}; border-color: {{ $brand['background'] }}; color: {{ $brand['text'] }};"@endif>{!! $slot !!}</a>
</td>
</tr>
</table>
</td>
</tr>
</table>
</td>
</tr>
</table>
