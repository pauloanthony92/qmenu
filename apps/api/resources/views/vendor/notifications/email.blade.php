<x-mail::message>
{{-- Título --}}
@if (! empty($greeting))
# {{ $greeting }}
@elseif ($level === 'error')
# Algo correu mal
@else
# Olá!
@endif

{{-- Texto antes do botão --}}
@foreach ($introLines as $line)
{{ $line }}

@endforeach

{{-- Botão --}}
@isset($actionText)
<x-mail::button :url="$actionUrl" :color="$level === 'error' ? 'error' : 'primary'">
{{ $actionText }}
</x-mail::button>
@endisset

{{-- Texto depois do botão --}}
@foreach ($outroLines as $line)
{{ $line }}

@endforeach

{{-- Despedida --}}
@if (! empty($salutation))
{{ $salutation }}
@else
A equipa QMenu
@endif

{{-- Endereço do botão, para quem não consegue carregar --}}
@isset($actionText)
<x-slot:subcopy>
Se o botão «{{ $actionText }}» não funcionar, copie este endereço para o browser: <span class="break-all">[{{ $displayableActionUrl }}]({{ $actionUrl }})</span>
</x-slot:subcopy>
@endisset
</x-mail::message>
