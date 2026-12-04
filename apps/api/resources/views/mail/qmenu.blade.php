<x-mail::message>
@if ($eyebrow)
<p class="eyebrow">{{ $eyebrow }}</p>

@endif
# {{ $title }}

@foreach ($paragraphs as $p)
{{ $p }}

@endforeach
@if ($button)
<x-mail::button :url="$button[1]">
{{ $button[0] }}
</x-mail::button>
@endif

A equipa QMenu
</x-mail::message>
