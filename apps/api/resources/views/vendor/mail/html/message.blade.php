<x-mail::layout>
{{-- Cabeçalho --}}
<x-slot:header>
<x-mail::header :url="'https://qmenu.pt'" />
</x-slot:header>

{{-- Corpo --}}
{!! $slot !!}

{{-- Nota por baixo --}}
@isset($subcopy)
<x-slot:subcopy>
<x-mail::subcopy>
{!! $subcopy !!}
</x-mail::subcopy>
</x-slot:subcopy>
@endisset

{{-- Rodapé --}}
<x-slot:footer>
<x-mail::footer>
**QMenu** · Menu digital, pedidos à mesa e pagamento para restaurantes.

[qmenu.pt](https://qmenu.pt) · [Ajuda](mailto:{{ config('qmenu.support_email') }}) · [Privacidade](https://qmenu.pt/privacidade)

© {{ date('Y') }} QMenu
</x-mail::footer>
</x-slot:footer>
</x-mail::layout>
