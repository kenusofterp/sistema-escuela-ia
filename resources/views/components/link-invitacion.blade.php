@props(['link'])

{{-- Link de invitación para copiar y mandar por WhatsApp (por si el mail no llega o no está configurado). --}}
<div x-data="{ copiado: false }" class="rounded-lg border border-blue-200 bg-blue-50 p-3 text-sm dark:border-blue-900 dark:bg-blue-950/40">
    <div class="mb-1 font-medium">Link de la invitación</div>
    <div class="mb-2 text-zinc-600 dark:text-zinc-400">También lo mandamos por mail. Si no le llega, copiá este link y pasáselo por WhatsApp (vence en 7 días y sirve una sola vez).</div>
    <div class="flex gap-2">
        <input type="text" readonly value="{{ $link }}" x-ref="link" @focus="$el.select()"
               class="flex-1 rounded border border-zinc-300 bg-white px-2 py-1 font-mono text-xs dark:border-zinc-600 dark:bg-zinc-900">
        <flux:button size="sm" icon="clipboard" x-on:click="navigator.clipboard.writeText($refs.link.value); copiado = true; setTimeout(() => copiado = false, 2000)">
            <span x-text="copiado ? '¡Copiado!' : 'Copiar'"></span>
        </flux:button>
    </div>
</div>
