<?php

use App\Actions\ClonarTema;
use App\Actions\PrepararTemaEditable;
use App\Enums\Sexo;
use App\Models\Curso;
use App\Models\Tema;
use App\Services\LayoutsBase;
use App\Services\ResolutorTema;
use Illuminate\Support\Facades\DB;
use Livewire\Volt\Component;

new class extends Component {
    public Curso $curso;

    /** @var array<string, string> sexo => "tema:ID" | "curso:ID" | "blanco" */
    public array $partida = ['varon' => '', 'mujer' => ''];

    /** Curso del que se copian todos los diseños. */
    public string $cursoOrigen = '';

    public bool $permiteCopiar = false;

    public function mount(Curso $curso): void
    {
        $this->authorize('view', $curso);
        $this->curso = $curso->load('maestra');
        $this->permiteCopiar = (bool) $curso->permite_copiar_disenos;
    }

    /** La maestra a cargo (o el directivo) habilita que otras maestras copien estos diseños. */
    public function updatedPermiteCopiar(): void
    {
        $this->authorize('gestionar', $this->curso);
        $this->curso->update(['permite_copiar_disenos' => $this->permiteCopiar]);
    }

    /** Reemplaza los diseños de varones y de mujeres por una copia de los de otro curso. */
    public function copiarCurso(PrepararTemaEditable $preparar, ResolutorTema $resolutor): void
    {
        $this->authorize('gestionar', $this->curso);
        $this->validate(['cursoOrigen' => ['required', 'integer']], ['cursoOrigen.required' => 'Elegí de qué curso copiar.']);
        $origen = $this->cursoCopiable((int) $this->cursoOrigen);

        DB::transaction(function () use ($origen, $preparar, $resolutor) {
            foreach (Sexo::cases() as $sexo) {
                $preparar($this->curso, $sexo, auth()->user(), $resolutor->delCurso($origen, $sexo));
            }
        });

        $this->cursoOrigen = '';
        session()->flash('ok', "Listo: se copiaron los diseños de {$origen->nombre()}. Podés editarlos sin cambiar los originales.");
    }

    /** Reemplaza el diseño del curso para ese sexo por una copia del elegido. */
    public function usarPartida(string $sexo, PrepararTemaEditable $preparar): void
    {
        $this->authorize('gestionar', $this->curso);
        $sexo = Sexo::from($sexo);
        $eleccion = $this->partida[$sexo->value] ?? '';
        [$clase, $id] = explode(':', $eleccion) + [null, null];

        $origen = match ($clase) {
            'tema' => Tema::findOrFail((int) $id),
            'curso' => app(ResolutorTema::class)->delCurso($this->cursoCopiable((int) $id), $sexo),
            'blanco' => new Tema([
                'nombre' => 'En blanco',
                'para_sexo' => $sexo,
                'layout_portada' => ['hoja' => ['fondo' => ['color' => '#ffffff']], 'elementos' => []],
                'layout_grupal' => ['hoja' => ['fondo' => ['color' => '#ffffff']], 'elementos' => [
                    LayoutsBase::basicoGrupal($sexo)['elementos'][1],
                ]],
            ]),
            default => null,
        };
        if (! $origen) {
            return;
        }
        // Si viene de un curso, el permiso ya se revisó en cursoCopiable().
        if ($clase === 'tema') {
            $this->authorize('view', $origen);
        }

        $preparar($this->curso, $sexo, auth()->user(), $origen);
        $this->partida[$sexo->value] = '';
        session()->flash('ok', "Listo: el diseño de {$sexo->plural()} ahora parte de «{$origen->nombre}». Podés editarlo.");
    }

    /** Saca la hoja extra del diseño de ese sexo. */
    public function quitarExtra(string $sexo, PrepararTemaEditable $preparar): void
    {
        $this->authorize('gestionar', $this->curso);
        $sexo = Sexo::from($sexo);
        if (! app(ResolutorTema::class)->delCurso($this->curso, $sexo)->tieneExtra()) {
            return;
        }

        $tema = $preparar($this->curso, $sexo, auth()->user());
        $borrador = $tema->borrador ?? [];
        unset($borrador['extra']);
        $tema->forceFill(['layout_extra' => null, 'borrador' => $borrador ?: null, 'version' => $tema->version + 1])->save();
        session()->flash('ok', "Listo: se quitó la hoja extra de {$sexo->plural()}.");
    }

    /** El directivo publica el diseño del curso como tema de la escuela. */
    public function compartir(string $sexo, ClonarTema $clonar): void
    {
        $tema = app(ResolutorTema::class)->delCurso($this->curso, Sexo::from($sexo));
        abort_unless($tema->exists, 404);
        $this->authorize('compartir', $tema);

        $clonar($tema, auth()->user(), $tema->nombre.' (escuela)', deLaEscuela: true);
        session()->flash('ok', 'El diseño quedó disponible para todas las maestras de la escuela.');
    }

    private function cursoCopiable(int $id): Curso
    {
        $curso = Curso::findOrFail($id);
        $this->authorize('copiarDisenos', $curso);

        return $curso;
    }

    public function with(ResolutorTema $resolutor): array
    {
        $user = auth()->user();

        return [
            'temas' => collect(Sexo::cases())->mapWithKeys(fn (Sexo $s) => [$s->value => $resolutor->delCurso($this->curso, $s)]),
            'disponibles' => Tema::disponiblesPara($user)->orderByRaw('escuela_id is not null')->orderBy('nombre')->get(),
            'otrosCursos' => Curso::disenosCopiablesPara($user)->whereKeyNot($this->curso->id)->with('maestra')
                ->orderByDesc('anio_lectivo')->ordenados()->get(),
            'puedeEditar' => $user->can('gestionar', $this->curso),
        ];
    }
}; ?>

<div>
    <x-curso-nav :curso="$curso" />

    @if (session('ok'))
        <flux:callout variant="success" icon="check-circle" :heading="session('ok')" class="mb-4" />
    @endif

    <flux:text class="mb-6">
        Cada curso tiene una portada y una hoja grupal para varones, y otra portada y hoja grupal para mujeres.
        El sexo de cada alumno decide qué diseño usa su portada. Si querés, sumá una <b>hoja extra</b>:
        se imprime una sola vez para varones y una para mujeres, como la grupal, al final del PDF.
    </flux:text>

    @if ($puedeEditar)
        <div class="mb-8 space-y-4 rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
            @if ($otrosCursos->isNotEmpty())
                <div class="flex flex-wrap items-end gap-2">
                    <flux:select wire:model="cursoOrigen" size="sm" class="max-w-md" label="Copiar todos los diseños de otro curso">
                        <flux:select.option value="">Elegí…</flux:select.option>
                        @foreach ($otrosCursos as $c)
                            <option value="{{ $c->id }}">{{ $c->nombre() }} {{ $c->turno->etiqueta() }} · {{ $c->anio_lectivo }}{{ $c->maestra && $c->user_id !== auth()->id() ? ' · '.$c->maestra->name : '' }}</option>
                        @endforeach
                    </flux:select>
                    <flux:button size="sm" variant="primary" icon="document-duplicate" wire:click="copiarCurso"
                                 wire:confirm="Se reemplazan todos los diseños de este curso (varones y mujeres) por una copia de los del curso elegido. ¿Seguimos?">
                        Copiar todo
                    </flux:button>
                </div>
            @endif
            <flux:switch wire:model.live="permiteCopiar" align="left"
                         label="Permitir que otras maestras de la escuela copien estos diseños"
                         description="Se llevan una copia: no cambian los tuyos ni ven a tus alumnos." />
        </div>
    @endif

    <div class="space-y-10">
        @foreach (\App\Enums\Sexo::cases() as $s)
            @php($tema = $temas[$s->value])
            <section wire:key="sexo-{{ $s->value }}">
                <div class="mb-3 flex flex-wrap items-center gap-3">
                    <flux:heading size="lg">{{ $s->plural() }}</flux:heading>
                    <flux:badge size="sm" :color="$tema->exists && $tema->escuela_id ? 'green' : 'zinc'">
                        {{ $tema->nombre }}{{ ! $tema->escuela_id ? ' · tema base' : '' }}
                    </flux:badge>
                    @if (auth()->user()->esDirectivo() && $tema->exists)
                        <flux:button size="xs" variant="ghost" icon="share" wire:click="compartir('{{ $s->value }}')">Compartir con la escuela</flux:button>
                    @endif
                </div>

                <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                    @foreach (['portada' => 'Portada individual', 'extra' => 'Hoja extra (una sola, al final)', 'grupal' => $s->tituloGrupal()] as $variante => $titulo)
                        @php($sinExtra = $variante === 'extra' && ! $tema->tieneExtra())
                        <div class="rounded-xl border p-3 {{ $sinExtra ? 'border-dashed border-zinc-300 dark:border-zinc-600' : 'border-zinc-200 dark:border-zinc-700' }}">
                            <div class="mb-2 flex items-center justify-between gap-2">
                                <span class="text-sm font-medium">{{ $titulo }}</span>
                                @if ($puedeEditar)
                                    <div class="flex gap-1">
                                        @if ($variante === 'extra' && ! $sinExtra)
                                            <flux:button size="sm" variant="ghost" icon="trash" wire:click="quitarExtra('{{ $s->value }}')"
                                                         wire:confirm="Se quita la hoja extra de {{ mb_strtolower($s->plural()) }}. ¿Seguimos?"
                                                         aria-label="Quitar hoja extra" />
                                        @endif
                                        <flux:button size="sm" variant="primary" :icon="$sinExtra ? 'plus' : 'paint-brush'"
                                                     :href="route('editor.show', [$curso, $s->value, $variante])">{{ $sinExtra ? 'Crear' : 'Editar' }}</flux:button>
                                    </div>
                                @endif
                            </div>
                            @if ($sinExtra)
                                <div class="flex aspect-[297/210] w-full items-center justify-center rounded bg-zinc-50 p-4 text-center text-sm text-zinc-500 dark:bg-white/5">
                                    Sin hoja extra.
                                </div>
                            @else
                                <div class="pointer-events-none aspect-[297/210] w-full overflow-hidden rounded bg-zinc-100">
                                    <iframe loading="lazy" class="h-full w-full" title="{{ $titulo }}"
                                            src="{{ route('cursos.vista-previa', [$curso, 'hoja' => 'diseno', 'sexo' => $s->value, 'variante' => $variante, 'v' => $tema->id.'-'.$tema->version]) }}"></iframe>
                                </div>
                            @endif
                        </div>
                    @endforeach
                </div>

                @if ($puedeEditar)
                    <div class="mt-3 flex flex-wrap items-end gap-2">
                        <flux:select wire:model="partida.{{ $s->value }}" size="sm" class="max-w-md" label="Empezar de otro diseño">
                            <flux:select.option value="">Elegí…</flux:select.option>
                            <optgroup label="Temas">
                                @foreach ($disponibles as $t)
                                    <option value="tema:{{ $t->id }}">
                                        {{ $t->nombre }} — {{ $t->escuela_id === null ? 'del sistema' : ($t->user_id === null ? 'de la escuela' : ($t->user_id === auth()->id() ? 'mío' : 'de '.$t->user?->name)) }}
                                    </option>
                                @endforeach
                            </optgroup>
                            @if ($otrosCursos->isNotEmpty())
                                <optgroup label="Copiar de otro curso o año">
                                    @foreach ($otrosCursos as $c)
                                        <option value="curso:{{ $c->id }}">{{ $c->nombre() }} {{ $c->turno->etiqueta() }} · {{ $c->anio_lectivo }}{{ $c->maestra && $c->user_id !== auth()->id() ? ' · '.$c->maestra->name : '' }}</option>
                                    @endforeach
                                </optgroup>
                            @endif
                            <option value="blanco">Hoja en blanco</option>
                        </flux:select>
                        <flux:button size="sm" wire:click="usarPartida('{{ $s->value }}')"
                                     wire:confirm="Se reemplaza el diseño de {{ mb_strtolower($s->plural()) }} de este curso por una copia del elegido. ¿Seguimos?">
                            Usar
                        </flux:button>
                    </div>
                @endif
            </section>
        @endforeach
    </div>
</div>
