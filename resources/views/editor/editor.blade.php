<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Editor · {{ match ($variante) { 'grupal' => $sexo->tituloGrupal(), 'extra' => 'Hoja extra '.mb_strtolower($sexo->plural()), default => 'Portada '.mb_strtolower($sexo->plural()) } }} · {{ $curso->nombre() }}</title>
    <style>{!! $fuentesCss !!}</style>
    @vite(['resources/css/app.css', 'resources/js/editor/index.js'])
    <style>
        [x-cloak] { display: none !important; }
        .ed-hoja .pe-el { cursor: move; }
        .ed-hoja .pe-el.ed-bloqueado { cursor: default; }
        .ed-hoja .pe-el:hover:not(.ed-seleccionado) { outline: 1px dashed rgba(59, 130, 246, .7); }
        .ed-hoja .pe-el.ed-seleccionado.ed-bloqueado { outline: 2px dashed #f59e0b; }
        .ed-hoja [contenteditable="plaintext-only"] { outline: 2px solid #3b82f6; cursor: text; background: rgba(255,255,255,.6); }
    </style>
</head>
<body class="h-screen overflow-hidden bg-zinc-100 text-zinc-900">
<div class="flex h-full flex-col" x-data="editorPortada(@js($config))" x-cloak>

    {{-- Barra superior --}}
    <header class="flex items-center gap-3 border-b border-zinc-200 bg-white px-4 py-2">
        <a href="{{ route('cursos.disenos', $curso) }}" class="ed-btn" title="Volver a los diseños del curso">←</a>
        <div class="min-w-0">
            <div class="truncate text-sm font-semibold">
                {{ match ($variante) { 'grupal' => 'Hoja grupal · '.$sexo->tituloGrupal(), 'extra' => 'Hoja extra · '.$sexo->plural(), default => 'Portada · '.$sexo->plural() } }}
                <span class="font-normal text-zinc-500">· {{ $curso->nombre() }} {{ $curso->anio_lectivo }}</span>
            </div>
            <div class="truncate text-xs text-zinc-500" x-text="cfg.temaNombre + ' · v' + cfg.version"></div>
        </div>

        <div class="ml-4 flex items-center gap-1">
            <button class="ed-btn" @click="deshacer()" :disabled="!puedeDeshacer" title="Deshacer (Ctrl+Z)">↶</button>
            <button class="ed-btn" @click="rehacer()" :disabled="!puedeRehacer" title="Rehacer (Ctrl+Y)">↷</button>
        </div>
        <div class="flex items-center gap-1">
            <button class="ed-btn" @click="zoom(-0.1)" title="Alejar">−</button>
            <button class="ed-btn w-16" @click="zoom(0)" title="Ajustar a la pantalla" x-text="Math.round(escala * 100) + '%'"></button>
            <button class="ed-btn" @click="zoom(0.1)" title="Acercar">+</button>
            <label class="ml-2 flex items-center gap-1 text-sm" title="Imán a bordes, centro y otros elementos, con guías"><input type="checkbox" x-model="iman"> Imán</label>
        </div>

        <div class="ml-2 flex items-center gap-2">
            <template x-if="cfg.variante === 'portada'">
                <select class="ed-campo w-56" x-model="alumnoId" @change="elegirAlumno()" title="Ver con los datos de un alumno real">
                    <option value="">Vista con datos de ejemplo</option>
                    <template x-for="a in cfg.alumnos" :key="a.id">
                        <option :value="a.id" x-text="a.nombre"></option>
                    </template>
                </select>
            </template>
            <template x-if="cfg.variante === 'grupal'">
                <label class="flex items-center gap-1 text-sm"><input type="checkbox" x-model="verAlumnosReales" @change="render()"> Alumnos reales</label>
            </template>
            <button class="ed-btn" @click="abrirVistaPrevia()">Vista previa exacta</button>
        </div>

        <div class="ml-auto flex items-center gap-3">
            <span class="text-xs" :class="estado === 'error' ? 'text-red-600' : 'text-zinc-500'">
                <span x-show="estado === 'pendiente'">Cambios sin autoguardar…</span>
                <span x-show="estado === 'guardando'">Guardando…</span>
                <span x-show="estado === 'guardado' || estado === 'error'" x-text="mensaje"></span>
            </span>
            <button class="ed-btn-prim" @click="guardarDiseno()" title="Ctrl+S">
                Guardar diseño<span x-show="sinGuardar">*</span>
            </button>
        </div>
    </header>

    <div x-show="mostrarRecuperar" class="flex items-center gap-3 bg-amber-50 px-4 py-2 text-sm text-amber-900">
        Hay cambios autoguardados que no se guardaron como diseño
        <span x-text="cfg.borrador ? '(' + new Date(cfg.borrador.guardado_at).toLocaleString() + ')' : ''"></span>.
        <button class="ed-btn" @click="recuperarBorrador()">Recuperarlos</button>
        <button class="ed-btn" @click="mostrarRecuperar = false">Seguir con el diseño guardado</button>
    </div>

    <div class="flex min-h-0 flex-1">
        {{-- Herramientas: agregar elementos --}}
        <aside class="w-56 shrink-0 overflow-y-auto border-r border-zinc-200 bg-white">
            <div class="ed-seccion">
                <div class="text-xs font-semibold uppercase tracking-wide text-zinc-500">Agregar</div>
                <div class="grid grid-cols-2 gap-2">
                    <button class="ed-btn" @click="agregar('texto')">T Texto</button>
                    <button class="ed-btn" @click="agregar('logo')">Logo</button>
                    <button class="ed-btn" @click="abrirBiblioteca('insertar')">Imagen</button>
                    <button class="ed-btn" @click="agregar('forma')">Recuadro</button>
                    <template x-if="cfg.variante === 'portada'">
                        <button class="ed-btn" @click="agregar('foto_alumno')">Foto alumno</button>
                    </template>
                    <template x-if="cfg.variante === 'grupal'">
                        <button class="ed-btn" @click="agregar('grilla')" :disabled="tieneGrilla" title="Una sola grilla por hoja">Grilla</button>
                    </template>
                </div>
                <div>
                    <label class="ed-etq">Campo automático</label>
                    <select class="ed-campo" @change="agregarCampo($event.target.value); $event.target.value = ''">
                        <option value="">Elegí un dato…</option>
                        <template x-for="(etq, campo) in cfg.campos" :key="campo">
                            <option :value="campo" x-text="etq"></option>
                        </template>
                    </select>
                    <p class="mt-1 text-xs text-zinc-500">Se completa solo con los datos de cada alumno, de la escuela y tuyos.</p>
                </div>
            </div>

            <div class="ed-seccion">
                <div class="text-xs font-semibold uppercase tracking-wide text-zinc-500">Fondo de la hoja</div>
                <div class="flex items-center gap-2">
                    <input type="color" class="h-8 w-12 rounded border" x-model="layout.hoja.fondo.color" @input="cambioFondo()">
                    <span class="text-xs text-zinc-500" x-text="layout.hoja.fondo.color"></span>
                </div>
                <div class="flex gap-2">
                    <button class="ed-btn flex-1" @click="abrirBiblioteca('fondo')">Imagen de fondo</button>
                    <button class="ed-btn" x-show="layout.hoja.fondo.imagen_id" @click="quitarFondoImagen()" title="Quitar imagen de fondo">✕</button>
                </div>
                <template x-if="layout.hoja.fondo.imagen_id">
                    <div class="space-y-2">
                        <label class="block"><span class="ed-etq">Difuminar la imagen de fondo</span>
                            <select class="ed-campo" x-model="layout.hoja.fondo.difuminado.lado" @change="cambioFondo()">
                                <option value="">No</option>
                                    <option value="izquierda">Lado izquierdo</option>
                                    <option value="derecha">Lado derecho</option>
                                    <option value="arriba">Arriba</option>
                                    <option value="abajo">Abajo</option>
                                    <option value="costados">Los dos costados</option>
                                    <option value="borde">Todo el borde</option>
                            </select>
                        </label>
                        <template x-if="layout.hoja.fondo.difuminado.lado">
                            <label class="block"><span class="ed-etq">Cuánto: <span x-text="layout.hoja.fondo.difuminado.cantidad + '%'"></span></span>
                                <input type="range" min="5" max="90" step="1" class="w-full" x-model.number="layout.hoja.fondo.difuminado.cantidad" @input="cambioFondo()">
                            </label>
                        </template>
                        <p class="text-xs text-zinc-500">Lo difuminado deja ver el color de fondo de la hoja.</p>
                    </div>
                </template>
            </div>

            <div class="ed-seccion">
                <div class="text-xs font-semibold uppercase tracking-wide text-zinc-500">Capas</div>
                <ul class="space-y-1 text-sm">
                    <template x-for="el in [...layout.elementos].sort((a, b) => (b.z || 0) - (a.z || 0))" :key="el.id">
                        <li>
                            <button class="flex w-full items-center gap-2 rounded px-2 py-1 text-left hover:bg-zinc-100"
                                    :class="el.id === seleccionadoId && 'bg-blue-50 text-blue-800'" @click="seleccionar(el.id)">
                                <span class="w-4 text-center text-xs" x-text="el.bloqueado ? '🔒' : ''"></span>
                                <span class="truncate" x-text="({texto: 'Texto', campo: 'Campo', logo: 'Logo', imagen: 'Imagen', foto_alumno: 'Foto', grilla: 'Grilla', forma: 'Recuadro'})[el.tipo] + (el.valor ? ': ' + el.valor : '')"></span>
                            </button>
                        </li>
                    </template>
                </ul>
            </div>
        </aside>

        {{-- Lienzo --}}
        <main x-ref="escenario" class="relative min-w-0 flex-1 overflow-auto">
            <div class="mx-auto my-6 shadow-lg" :style="`width:${1122.52 * escala}px;height:${793.7 * escala}px`">
                <div :style="`transform:scale(${escala});transform-origin:0 0;width:297mm;height:210mm`"
                     @mousedown="clicHoja($event)" @dblclick="dobleClic($event)">
                    <div x-ref="hoja" class="ed-hoja"></div>
                </div>
            </div>
            <p class="pb-4 text-center text-xs text-zinc-500">
                Doble clic en un texto para escribir · Flechas para mover (Shift: 5 mm) · Supr para borrar · Ctrl+D duplicar
            </p>
        </main>

        {{-- Propiedades --}}
        <aside class="w-72 shrink-0 overflow-y-auto border-l border-zinc-200 bg-white" @input="sel && cambio()" @change="sel && cambio()">
            <template x-if="!sel">
                <div class="p-4 text-sm text-zinc-500">
                    Hacé clic en un elemento de la hoja para cambiarle la letra, el color o el tamaño.
                    Arrastralo con el mouse para moverlo; usá las esquinas para agrandarlo y el círculo de arriba para rotarlo.
                </div>
            </template>

            <template x-if="sel">
                <div>
                    <div class="ed-seccion">
                        <div class="flex flex-wrap gap-1">
                            <button class="ed-btn" @click="capa('frente')" title="Traer al frente">⤒</button>
                            <button class="ed-btn" @click="capa('adelante')" title="Adelante">↑</button>
                            <button class="ed-btn" @click="capa('atras')" title="Atrás">↓</button>
                            <button class="ed-btn" @click="capa('fondo')" title="Enviar al fondo">⤓</button>
                            <button class="ed-btn" @click="duplicar()" title="Duplicar (Ctrl+D)">⧉</button>
                            <button class="ed-btn" @click="alternarBloqueo()" :title="sel.bloqueado ? 'Desbloquear' : 'Bloquear'" x-text="sel.bloqueado ? '🔒' : '🔓'"></button>
                            <button class="ed-btn text-red-600" @click="borrar()" title="Borrar (Supr)">🗑</button>
                        </div>
                        <div class="flex flex-wrap gap-1">
                            <button class="ed-btn" @click="alinear('izquierda')" title="Alinear a la izquierda de la hoja">⇤</button>
                            <button class="ed-btn" @click="alinear('centro')" title="Centrar horizontalmente">↔</button>
                            <button class="ed-btn" @click="alinear('derecha')" title="Alinear a la derecha">⇥</button>
                            <button class="ed-btn" @click="alinear('arriba')" title="Arriba">⤒</button>
                            <button class="ed-btn" @click="alinear('medio')" title="Centrar verticalmente">↕</button>
                            <button class="ed-btn" @click="alinear('abajo')" title="Abajo">⤓</button>
                        </div>
                        <div class="grid grid-cols-3 gap-2">
                            <label><span class="ed-etq">X mm</span><input type="number" step="0.5" class="ed-campo" x-model.number="sel.x"></label>
                            <label><span class="ed-etq">Y mm</span><input type="number" step="0.5" class="ed-campo" x-model.number="sel.y"></label>
                            <label><span class="ed-etq">Giro °</span><input type="number" step="1" class="ed-campo" x-model.number="sel.rotacion"></label>
                            <label><span class="ed-etq">Ancho</span><input type="number" step="0.5" min="1" class="ed-campo" x-model.number="sel.ancho"></label>
                            <label><span class="ed-etq">Alto</span><input type="number" step="0.5" min="1" class="ed-campo" x-model.number="sel.alto"></label>
                        </div>
                    </div>

                    {{-- Texto y campos --}}
                    <template x-if="sel.tipo === 'texto' || sel.tipo === 'campo'">
                        <div class="ed-seccion">
                            <template x-if="sel.tipo === 'texto'">
                                <label class="block"><span class="ed-etq">Texto</span>
                                    <textarea rows="2" class="ed-campo" x-model="sel.valor"></textarea>
                                    <span class="text-xs text-zinc-500">Podés incluir campos entre llaves, por ejemplo {anio}.</span>
                                </label>
                            </template>
                            <template x-if="sel.tipo === 'campo'">
                                <label class="block"><span class="ed-etq">Dato</span>
                                    <select class="ed-campo" x-model="sel.valor">
                                        <template x-for="(etq, campo) in cfg.campos" :key="campo">
                                            <option :value="campo" x-text="etq" :selected="campo === sel.valor"></option>
                                        </template>
                                    </select>
                                </label>
                            </template>
                            @include('editor.estilo-texto', ['modelo' => 'sel.estilo'])
                            <label class="flex items-center gap-2 text-sm">
                                <input type="checkbox" x-model="sel.estilo.ajustar_ancho">
                                Ajustar al ancho <span class="text-xs text-zinc-500">(apellidos largos en una línea)</span>
                            </label>
                        </div>
                    </template>

                    {{-- Imagen --}}
                    <template x-if="sel.tipo === 'imagen'">
                        <div class="ed-seccion">
                            <button class="ed-btn w-full" @click="abrirBiblioteca('reemplazar')">Cambiar imagen</button>
                            <label class="block"><span class="ed-etq">Ajuste</span>
                                <select class="ed-campo" x-model="sel.ajuste">
                                    <option value="contain">Entera (sin recortar)</option>
                                    <option value="cover">Llenar el recuadro (recorta)</option>
                                    <option value="fill">Estirar</option>
                                </select>
                            </label>
                            <label class="block"><span class="ed-etq">Opacidad</span>
                                <input type="range" min="0.1" max="1" step="0.05" class="w-full" x-model.number="sel.opacidad" :value="sel.opacidad ?? 1">
                            </label>
                            <label class="block"><span class="ed-etq">Difuminar borde</span>
                                <select class="ed-campo" x-model="sel.difuminado.lado">
                                    <option value="">No</option>
                                    <option value="izquierda">Lado izquierdo</option>
                                    <option value="derecha">Lado derecho</option>
                                    <option value="arriba">Arriba</option>
                                    <option value="abajo">Abajo</option>
                                    <option value="costados">Los dos costados</option>
                                    <option value="borde">Todo el borde</option>
                                </select>
                            </label>
                            <template x-if="sel.difuminado.lado">
                                <label class="block"><span class="ed-etq">Cuánto se difumina: <span x-text="sel.difuminado.cantidad + '%'"></span></span>
                                    <input type="range" min="5" max="90" step="1" class="w-full" x-model.number="sel.difuminado.cantidad">
                                </label>
                            </template>
                            <p class="text-xs text-zinc-500" x-show="sel.difuminado.lado && sel.ajuste === 'contain'">Con «Entera» el difuminado se aplica al recuadro: queda mejor con «Llenar el recuadro».</p>
                        </div>
                    </template>

                    {{-- Foto del alumno y recuadros --}}
                    <template x-if="sel.tipo === 'foto_alumno' || sel.tipo === 'forma'">
                        <div class="ed-seccion">
                            <label class="block"><span class="ed-etq">Forma</span>
                                <select class="ed-campo" x-model="sel.forma">
                                    <option value="rectangulo">Rectángulo</option>
                                    <option value="redondeado">Rectángulo redondeado</option>
                                    <option value="ovalo">Óvalo</option>
                                    <option value="circulo">Círculo</option>
                                </select>
                            </label>
                            <template x-if="sel.tipo === 'forma'">
                                <label class="flex items-center gap-2"><span class="ed-etq m-0">Relleno</span>
                                    <input type="color" class="h-8 w-12 rounded border" :value="sel.relleno === 'transparent' ? '#ffffff' : sel.relleno" @input="sel.relleno = $event.target.value">
                                    <label class="text-xs"><input type="checkbox" :checked="sel.relleno === 'transparent'" @change="sel.relleno = $event.target.checked ? 'transparent' : '#ffffff'"> Transparente</label>
                                </label>
                            </template>
                            <div class="flex items-end gap-2">
                                <label><span class="ed-etq">Marco</span><input type="color" class="h-8 w-12 rounded border" x-model="sel.marco.color"></label>
                                <label class="flex-1"><span class="ed-etq">Grosor mm</span><input type="number" step="0.1" min="0" max="10" class="ed-campo" x-model.number="sel.marco.ancho"></label>
                            </div>
                        </div>
                    </template>

                    {{-- Grilla de alumnos --}}
                    <template x-if="sel.tipo === 'grilla'">
                        <div class="ed-seccion">
                            <div class="grid grid-cols-2 gap-2">
                                <label><span class="ed-etq">Columnas</span>
                                    <select class="ed-campo" x-model="sel.grilla.columnas">
                                        <option value="auto">Automático</option>
                                        <template x-for="n in [2,3,4,5,6,7,8]" :key="n"><option :value="n" x-text="n"></option></template>
                                    </select>
                                </label>
                                <label><span class="ed-etq">Forma de la foto</span>
                                    <select class="ed-campo" x-model="sel.grilla.forma">
                                        <option value="ovalo">Óvalo</option>
                                        <option value="circulo">Círculo</option>
                                        <option value="redondeado">Redondeada</option>
                                        <option value="rectangulo">Rectángulo</option>
                                    </select>
                                </label>
                                <label><span class="ed-etq">Separación mm</span><input type="number" step="0.5" min="0" class="ed-campo" x-model.number="sel.grilla.separacion"></label>
                                <div class="flex items-end gap-1">
                                    <label><span class="ed-etq">Marco</span><input type="color" class="h-8 w-10 rounded border" x-model="sel.grilla.marco.color"></label>
                                    <label class="flex-1"><span class="ed-etq">mm</span><input type="number" step="0.1" min="0" class="ed-campo" x-model.number="sel.grilla.marco.ancho"></label>
                                </div>
                            </div>
                            <div class="text-xs font-semibold text-zinc-500">Nombres</div>
                            @include('editor.estilo-texto', ['modelo' => 'sel.grilla.nombre', 'sinContorno' => true])
                            <p class="text-xs text-zinc-500">Con columnas automáticas: hasta 8 alumnos 2×4, 9–15 3×5, 16–24 4×6, 25–30 5×6, 31–36 6×6. Siempre entra en una sola hoja.</p>
                        </div>
                    </template>
                </div>
            </template>
        </aside>
    </div>

    {{-- Biblioteca de imágenes --}}
    <div x-show="biblioteca.abierta" class="fixed inset-0 z-50 flex items-center justify-center bg-black/40" @keydown.escape.window="biblioteca.abierta = false">
        <div class="flex max-h-[85vh] w-[52rem] flex-col rounded-xl bg-white shadow-xl" @click.outside="biblioteca.abierta = false">
            <div class="flex items-center gap-3 border-b p-4">
                <h2 class="font-semibold" x-text="biblioteca.modo === 'fondo' ? 'Imagen de fondo' : 'Elegí una imagen'"></h2>
                <select class="ed-campo ml-auto w-40" x-model="biblioteca.filtro">
                    <option value="todas">Todas</option>
                    <option value="mia">Mías</option>
                    <option value="escuela">De la escuela</option>
                    <option value="sistema">Del sistema</option>
                    <option value="fondo">Fondos</option>
                    <option value="dibujo">Dibujos</option>
                    <option value="foto">Fotos</option>
                </select>
                <button class="ed-btn" @click="biblioteca.abierta = false">✕</button>
            </div>
            <div class="grid flex-1 grid-cols-5 gap-3 overflow-y-auto p-4">
                <template x-if="biblioteca.cargando"><p class="col-span-5 text-sm text-zinc-500">Cargando…</p></template>
                <template x-for="img in imagenesFiltradas" :key="img.id">
                    <button class="group flex flex-col gap-1 rounded-lg border p-1 hover:border-blue-500" @click="usarImagen(img)">
                        <span class="flex aspect-square items-center justify-center overflow-hidden rounded bg-[repeating-conic-gradient(#f4f4f5_0_25%,#fff_0_50%)] bg-[length:12px_12px]">
                            <img :src="img.url" class="max-h-full max-w-full object-contain" loading="lazy" alt="">
                        </span>
                        <span class="truncate text-xs" x-text="img.nombre"></span>
                    </button>
                </template>
            </div>
            <form class="space-y-2 border-t bg-zinc-50 p-4 text-sm" @submit.prevent="subirImagen()">
                <div class="flex flex-wrap items-center gap-3">
                    <input type="file" x-ref="archivoImagen" accept=".jpg,.jpeg,.png,.webp,.svg">
                    <select class="ed-campo w-32" x-model="biblioteca.tipo">
                        <option value="dibujo">Dibujo</option>
                        <option value="fondo">Fondo</option>
                        <option value="foto">Foto</option>
                    </select>
                    @if (auth()->user()->esDirectivo())
                        <label class="flex items-center gap-1"><input type="checkbox" x-model="biblioteca.compartida"> Compartir con la escuela</label>
                    @endif
                    <button class="ed-btn-prim" :disabled="biblioteca.subiendo" x-text="biblioteca.subiendo ? 'Subiendo…' : 'Subir y usar'"></button>
                </div>
                <label class="flex items-start gap-2">
                    <input type="checkbox" x-model="biblioteca.derechos" class="mt-0.5">
                    <span>Tengo derecho a usar esta imagen. No uso personajes ni marcas con licencia (Disney, Marvel, Barbie, escudos de clubes, etc.) sin autorización.</span>
                </label>
                <p class="text-red-600" x-show="biblioteca.error" x-text="biblioteca.error"></p>
            </form>
        </div>
    </div>

    {{-- Vista previa exacta --}}
    <div x-show="vistaPrevia.abierta" class="fixed inset-0 z-50 flex items-center justify-center bg-black/50" @keydown.escape.window="vistaPrevia.abierta = false">
        <div class="flex h-[90vh] w-[90vw] flex-col rounded-xl bg-white shadow-xl" @click.outside="vistaPrevia.abierta = false">
            <div class="flex items-center border-b px-4 py-2">
                <h2 class="font-semibold">Vista previa exacta (así sale en el PDF)</h2>
                <button class="ed-btn ml-auto" @click="vistaPrevia.abierta = false">✕</button>
            </div>
            <p class="p-4 text-sm text-zinc-500" x-show="vistaPrevia.cargando">Preparando…</p>
            <template x-if="vistaPrevia.abierta && !vistaPrevia.cargando">
                <iframe class="flex-1" :srcdoc="vistaPrevia.html" title="Vista previa"></iframe>
            </template>
        </div>
    </div>
</div>
</body>
</html>
