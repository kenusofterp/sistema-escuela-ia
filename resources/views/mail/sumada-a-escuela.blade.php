<x-mail::message>
# ¡Hola!

Te sumaron a **{{ $escuela }}** como **{{ $rol }}** en el generador de portadas.

Entrá con tu cuenta de siempre (el mismo email y contraseña). Como ahora trabajás en más de una escuela,
vas a ver en el menú de la izquierda un selector **Escuela** para elegir en cuál trabajar.

<x-mail::button :url="$url">
Entrar
</x-mail::button>

Gracias,<br>
{{ config('app.name') }}
</x-mail::message>
