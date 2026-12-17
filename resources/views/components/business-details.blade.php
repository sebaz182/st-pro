@props(['blocks' => [], 'compact' => false])
@foreach ($blocks as $block)
<p>
@unless ($compact)
<strong>{{ $block['title'] }}</strong><br>
@endunless
@foreach ($block['items'] as $item)
@php($text = $item['key'] === 'address' ? $item['value'] : $item['label'].': '.$item['value'])
@if ($item['href'])
<a href="{{ $item['href'] }}">{{ $text }}</a>@else{{ $text }}@endif<br>
@endforeach
</p>
@endforeach
