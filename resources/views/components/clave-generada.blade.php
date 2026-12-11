@props(['email', 'clave'])

{{-- Datos de acceso recién generados: se muestran una sola vez para pasárselos a la persona. --}}
<div x-data="{ copiado: false }" class="rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm dark:border-amber-800 dark:bg-amber-950/40" data-clave-generada>
    <div class="mb-1 font-medium">Datos para entrar (se muestran una sola vez)</div>
    <div class="mb-2 text-zinc-600 dark:text-zinc-400">
        Pasáselos a la persona. Después puede cambiar la contraseña desde su perfil, o usar “¿Olvidaste tu contraseña?” en el ingreso.
    </div>
    <div class="flex flex-wrap items-center gap-2">
        <code class="rounded bg-white px-2 py-1 dark:bg-zinc-900" x-ref="datos">Entrá a {{ url('/login') }} — Usuario: {{ $email }} — Contraseña: {{ $clave }}</code>
        <flux:button size="sm" icon="clipboard" x-on:click="navigator.clipboard.writeText($refs.datos.innerText); copiado = true; setTimeout(() => copiado = false, 2000)">
            <span x-text="copiado ? '¡Copiado!' : 'Copiar'"></span>
        </flux:button>
    </div>
</div>
