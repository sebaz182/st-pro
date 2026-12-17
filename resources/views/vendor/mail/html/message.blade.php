@php($business = \App\Models\BusinessProfile::current())
@php($blocks = \App\Support\BusinessDetails::for($business)->blocks(['address', 'contact']))
<x-mail::layout>
{{-- Header --}}
<x-slot:header>
<x-mail::header :url="config('app.url')">
{{ $business->name }}
</x-mail::header>
</x-slot:header>

{{-- Body --}}
{!! $slot !!}

{{-- Subcopy --}}
@isset($subcopy)
<x-slot:subcopy>
<x-mail::subcopy>
{!! $subcopy !!}
</x-mail::subcopy>
</x-slot:subcopy>
@endisset

{{-- Footer --}}
<x-slot:footer>
<x-mail::footer>
**{{ \App\Support\Markdown::escape($business->name) }}**

<x-business-details :blocks="$blocks" compact />
</x-mail::footer>
</x-slot:footer>
</x-mail::layout>
