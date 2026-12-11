@props(['label' => null, 'description' => null])

{{--
    Fecha en formato argentino (dd/mm/aaaa), sin depender del idioma del navegador
    (el <input type="date"> nativo muestra mm/dd/yyyy en un Chrome en inglés).
    Uso: <x-fecha wire:model="vencimiento" label="Vencimiento" />
    Al servidor le llega "aaaa-mm-dd", "" si está vacía, o "invalida" (para que falle la regla date).
--}}
@php($modelo = $attributes->wire('model')->value())

<flux:field>
    @if ($label) <flux:label>{{ $label }}</flux:label> @endif
    @if ($description) <flux:description>{{ $description }}</flux:description> @endif

    <div x-data="{
            iso: '',
            txt: '',
            aTexto(v) {
                const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(v || '');
                return m ? `${m[3]}/${m[2]}/${m[1]}` : (v === 'invalida' ? this.txt : '');
            },
            aIso(t) {
                if (!t) return '';
                const m = /^(\d{2})\/(\d{2})\/(\d{4})$/.exec(t);
                if (!m) return 'invalida';
                const [d, mes, a] = [+m[1], +m[2], +m[3]];
                const f = new Date(a, mes - 1, d);
                return f.getFullYear() === a && f.getMonth() === mes - 1 && f.getDate() === d ? `${m[3]}-${m[2]}-${m[1]}` : 'invalida';
            },
            init() {
                this.txt = this.aTexto(this.iso);
                this.$watch('iso', (v) => { if (this.aIso(this.txt) !== v) this.txt = this.aTexto(v); });
            },
         }"
         x-modelable="iso" {{ $attributes->whereStartsWith('wire:model') }}>
        <flux:input x-mask="99/99/9999" x-model="txt" x-on:input="iso = aIso(txt)" x-on:blur="iso = aIso(txt)"
                    placeholder="dd/mm/aaaa" inputmode="numeric" autocomplete="off" icon-trailing="calendar-days"
                    {{ $attributes->except(['label', 'description'])->whereDoesntStartWith('wire:model') }} />
    </div>

    @if ($modelo) <flux:error :name="$modelo" /> @endif
</flux:field>
