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
    {{ $slot }}

    {{-- Subcopy --}}
    @isset($subcopy)
        <x-slot:subcopy>
            <x-mail::subcopy>
                {{ $subcopy }}
            </x-mail::subcopy>
        </x-slot:subcopy>
    @endisset

    {{-- Footer --}}
    <x-slot:footer>
        <x-mail::footer>
            {{ $business->name }}
@foreach ($blocks as $block)
@foreach ($block['items'] as $item)
            {{ $item['key'] === 'address' ? $item['value'] : $item['label'].': '.$item['value'] }}
@endforeach
@endforeach
        </x-mail::footer>
    </x-slot:footer>
</x-mail::layout>
