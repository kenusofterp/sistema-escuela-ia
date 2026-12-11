<?php

namespace App\Http\Controllers;

use App\Actions\PrepararTemaEditable;
use App\Enums\Sexo;
use App\Models\Alumno;
use App\Models\Curso;
use App\Models\Imagen;
use App\Models\Tema;
use App\Services\ArmadorDocumento;
use App\Services\Placeholders;
use App\Services\ValidadorLayout;
use App\Support\Archivos;
use App\Support\Fuentes;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class EditorController extends Controller
{
    public function show(Curso $curso, string $sexo, string $variante, PrepararTemaEditable $preparar, ArmadorDocumento $armador): View
    {
        Gate::authorize('gestionar', $curso);
        abort_unless(in_array($variante, Tema::VARIANTES, true), 404);
        $sexo = Sexo::tryFrom($sexo) ?? abort(404);

        $tema = $preparar($curso, $sexo, request()->user());
        $layout = $tema->layout($variante);
        $borrador = $tema->borrador[$variante] ?? null;

        $idsImagenes = array_unique(array_merge(
            $armador->imagenesDelLayout($layout),
            $borrador ? $armador->imagenesDelLayout($borrador['layout'] ?? []) : [],
        ));

        $curso->load('escuela', 'maestra');

        return view('editor.editor', [
            'curso' => $curso,
            'tema' => $tema,
            'sexo' => $sexo,
            'variante' => $variante,
            'fuentesCss' => Fuentes::css(inline: false),
            'config' => [
                'temaId' => $tema->id,
                'temaNombre' => $tema->nombre,
                'version' => $tema->version,
                'variante' => $variante,
                'sexo' => $sexo->value,
                'layout' => $layout,
                'borrador' => $borrador,
                'datos' => [
                    'campos' => Placeholders::ejemplo($curso),
                    'logo' => Archivos::logo($curso->escuela),
                    'imagenes' => (object) Imagen::withoutGlobalScopes()->whereIn('id', $idsImagenes)->get()
                        ->mapWithKeys(fn (Imagen $i) => [$i->id => Archivos::imagen($i)])->all(),
                    'tramos' => config('portadas.grilla_tramos'),
                ],
                'campos' => collect(config('portadas.campos'))
                    ->reject(fn ($e, $c) => $variante !== 'portada' && in_array($c, config('portadas.campos_solo_portada'), true))
                    ->all(),
                'fuentes' => Fuentes::nombres(),
                'alumnos' => $curso->inscriptosOrdenados($variante === 'portada' ? $sexo : null)
                    ->map(fn ($i) => ['id' => $i->alumno_id, 'nombre' => $i->alumno->apellidoNombre(), 'sexo' => $i->alumno->sexo->value])
                    ->values(),
                'urls' => [
                    'borrador' => route('editor.borrador', $tema),
                    'guardar' => route('editor.guardar', $tema),
                    'alumno' => route('editor.alumno', [$curso, '__ID__']),
                    'grupo' => route('editor.grupo', [$curso, $sexo->value]),
                    'vistaPrevia' => route('editor.vista-previa', $curso),
                    'biblioteca' => route('biblioteca.json'),
                    'subirImagen' => route('biblioteca.subir'),
                    'volver' => route('cursos.disenos', $curso),
                ],
            ],
        ]);
    }

    /** Campos y foto de un alumno real, para la vista previa en el editor. */
    public function alumno(Curso $curso, Alumno $alumno): JsonResponse
    {
        Gate::authorize('gestionar', $curso);
        abort_unless($curso->inscripciones()->where('alumno_id', $alumno->id)->exists(), 404);

        return response()->json([
            'campos' => Placeholders::para($curso->load('escuela', 'maestra'), $alumno),
            'foto' => Archivos::foto($alumno),
        ]);
    }

    /** Alumnos de un sexo (nombre de la grilla y foto) para previsualizar la grilla. */
    public function grupo(Curso $curso, string $sexo): JsonResponse
    {
        Gate::authorize('gestionar', $curso);
        $sexo = Sexo::tryFrom($sexo) ?? abort(404);

        return response()->json([
            'alumnos' => $curso->inscriptosOrdenados($sexo)
                ->map(fn ($i) => ['nombre' => $i->alumno->nombreGrilla(), 'foto' => Archivos::foto($i->alumno)])
                ->values(),
        ]);
    }

    /** "Vista previa exacta": el layout actual del editor por el mismo camino que el PDF. */
    public function vistaPrevia(Request $request, Curso $curso, ValidadorLayout $validador, ArmadorDocumento $armador): Response
    {
        Gate::authorize('gestionar', $curso);
        $datos = $request->validate([
            'variante' => ['required', 'in:portada,grupal,extra'],
            'sexo' => ['required', 'in:varon,mujer'],
            'alumno_id' => ['nullable', 'integer'],
            'layout' => ['required', 'array'],
        ]);
        $layout = $validador->validar($datos['layout'], $datos['variante'], $curso->escuela_id);
        $sexo = Sexo::from($datos['sexo']);

        if ($datos['variante'] === 'grupal') {
            $alumnos = $curso->inscriptosOrdenados($sexo)->pluck('alumno');
            $alumno = null;
        } elseif ($datos['variante'] === 'extra') {
            $alumnos = collect();
            $alumno = null;
        } else {
            $alumnos = collect();
            $alumno = $datos['alumno_id']
                ? $curso->inscripciones()->where('alumno_id', $datos['alumno_id'])->firstOrFail()->alumno
                : new Alumno(['apellido' => 'Apellido', 'nombre' => 'Nombre', 'sexo' => $sexo]);
        }

        $hoja = ['tipo' => $datos['variante'], 'sexo' => $sexo, 'layout' => $layout, 'alumno' => $alumno, 'alumnos' => $alumnos];

        return response($armador->html($curso, collect([$hoja]), pantalla: true));
    }

    /** Autoguardado: no pisa la versión activa. */
    public function borrador(Request $request, Tema $tema, ValidadorLayout $validador): JsonResponse
    {
        Gate::authorize('update', $tema);
        $datos = $request->validate(['variante' => ['required', 'in:portada,grupal,extra'], 'layout' => ['required', 'array']]);
        $layout = $validador->validar($datos['layout'], $datos['variante'], $tema->escuela_id);

        $borrador = $tema->borrador ?? [];
        $borrador[$datos['variante']] = ['layout' => $layout, 'guardado_at' => now()->toIso8601String()];
        $tema->forceFill(['borrador' => $borrador])->save();

        return response()->json(['ok' => true, 'guardado_at' => now()->format('H:i:s')]);
    }

    /** "Guardar diseño": pasa a ser la versión activa del curso. */
    public function guardar(Request $request, Tema $tema, ValidadorLayout $validador): JsonResponse
    {
        Gate::authorize('update', $tema);
        $datos = $request->validate(['variante' => ['required', 'in:portada,grupal,extra'], 'layout' => ['required', 'array']]);
        $layout = $validador->validar($datos['layout'], $datos['variante'], $tema->escuela_id);

        $borrador = $tema->borrador ?? [];
        unset($borrador[$datos['variante']]);

        $tema->forceFill([
            Tema::columnaLayout($datos['variante']) => $layout,
            'borrador' => $borrador ?: null,
            'version' => $tema->version + 1,
        ])->save();

        return response()->json(['ok' => true, 'version' => $tema->version, 'layout' => $layout]);
    }
}
