{{-- Controles de estilo de texto. $modelo: expresión Alpine del objeto estilo (ej. "sel.estilo"). --}}
<div class="grid grid-cols-[1fr_5rem] gap-2">
    <label><span class="ed-etq">Letra</span>
        <select class="ed-campo" x-model="{{ $modelo }}.fuente">
            <template x-for="f in cfg.fuentes" :key="f">
                <option :value="f" x-text="f" :style="`font-family:'${f}'`" :selected="f === {{ $modelo }}.fuente"></option>
            </template>
        </select>
    </label>
    <label><span class="ed-etq">Tamaño pt</span><input type="number" min="4" max="300" step="1" class="ed-campo" x-model.number="{{ $modelo }}.tamano"></label>
</div>
<div class="flex flex-wrap items-center gap-2">
    <input type="color" class="h-8 w-10 rounded border" x-model="{{ $modelo }}.color" title="Color">
    <label class="ed-btn" :class="{{ $modelo }}.negrita && 'bg-zinc-200'"><input type="checkbox" class="hidden" x-model="{{ $modelo }}.negrita"><b>N</b></label>
    <label class="ed-btn" :class="{{ $modelo }}.cursiva && 'bg-zinc-200'"><input type="checkbox" class="hidden" x-model="{{ $modelo }}.cursiva"><i>K</i></label>
    <label class="ed-btn" :class="{{ $modelo }}.mayusculas && 'bg-zinc-200'" title="Mayúsculas"><input type="checkbox" class="hidden" x-model="{{ $modelo }}.mayusculas">AA</label>
    @foreach (['left' => '⯇', 'center' => '≡', 'right' => '⯈'] as $valor => $icono)
        <label class="ed-btn" :class="({{ $modelo }}.alinear || 'center') === '{{ $valor }}' && 'bg-zinc-200'" title="Alinear">
            <input type="radio" class="hidden" value="{{ $valor }}" x-model="{{ $modelo }}.alinear">{{ $icono }}
        </label>
    @endforeach
</div>
@empty($sinContorno)
    <div class="grid grid-cols-3 gap-2">
        <label><span class="ed-etq">Vertical</span>
            <select class="ed-campo" x-model="{{ $modelo }}.vertical">
                <option value="">Centro</option>
                <option value="arriba">Arriba</option>
                <option value="abajo">Abajo</option>
            </select>
        </label>
        <label><span class="ed-etq">Contorno</span><input type="color" class="h-8 w-full rounded border" x-model="{{ $modelo }}.contorno.color"></label>
        <label><span class="ed-etq">Grosor mm</span><input type="number" min="0" max="5" step="0.1" class="ed-campo" x-model.number="{{ $modelo }}.contorno.ancho"></label>
    </div>
    <label class="block"><span class="ed-etq">Interlineado</span>
        <input type="range" min="0.7" max="2" step="0.05" class="w-full" x-model.number="{{ $modelo }}.interlineado" :value="{{ $modelo }}.interlineado ?? 1.15">
    </label>
@endempty
