<x-mail::layout>
{{-- Header --}}
<x-slot:header>
<x-mail::header :url="config('app.url')">
{{ config('app.name') }}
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
**{{ config('app.name') }}** · Futebol lance a lance, ao vivo.<br>
[{{ preg_replace('#^https?://#', '', rtrim((string) config('app.url'), '/')) }}]({{ config('app.url') }})

E-mail automático, enviado para a sua conta. Não precisa responder.
</x-mail::footer>
</x-slot:footer>
</x-mail::layout>
