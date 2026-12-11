<x-mail::message>
# ¡Hola!

Te invitaron a sumarte a **{{ $escuela }}** como **{{ $rol }}** en el generador de portadas.

<x-mail::button :url="$url">
Crear mi cuenta
</x-mail::button>

La invitación vence el {{ $vence }}.

Gracias,<br>
{{ config('app.name') }}
</x-mail::message>
