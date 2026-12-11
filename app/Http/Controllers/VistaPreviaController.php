<?php

namespace App\Http\Controllers;

use App\Enums\Sexo;
use App\Models\Alumno;
use App\Models\Curso;
use App\Services\ArmadorDocumento;
use App\Services\PlanificadorHojas;
use App\Services\ResolutorTema;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * HTML de una hoja tal como se va a imprimir (mismo renderizador que el PDF),
 * para mostrar en un iframe.
 *   ?hoja=portada&alumno=ID
 *   ?hoja=grupal&sexo=varon|mujer
 *   ?hoja=extra&sexo=varon|mujer
 *   ?hoja=diseno&sexo=varon|mujer&variante=portada|grupal|extra   (miniatura del diseño del curso)
 */
class VistaPreviaController extends Controller
{
    public function __invoke(Request $request, Curso $curso, PlanificadorHojas $plan, ArmadorDocumento $armador, ResolutorTema $temas): Response
    {
        Gate::authorize('view', $curso);

        $datos = $request->validate([
            'hoja' => ['required', 'in:portada,grupal,extra,diseno'],
            'alumno' => ['required_if:hoja,portada', 'integer'],
            'sexo' => ['required_unless:hoja,portada', 'in:varon,mujer'],
            'variante' => ['required_if:hoja,diseno', 'in:portada,grupal,extra'],
        ]);

        $hojas = match ($datos['hoja']) {
            'portada' => $plan->portadas($curso, [(int) $datos['alumno']]),
            'grupal' => collect([$plan->grupal($curso, Sexo::from($datos['sexo']))]),
            'extra' => collect([$plan->extra($curso, Sexo::from($datos['sexo']))]),
            'diseno' => collect([$this->diseno($curso, Sexo::from($datos['sexo']), $datos['variante'], $temas)]),
        };

        abort_if($hojas->isEmpty(), 404);

        return response($armador->html($curso, $hojas, pantalla: true))
            ->header('X-Frame-Options', 'SAMEORIGIN');
    }

    private function diseno(Curso $curso, Sexo $sexo, string $variante, ResolutorTema $temas): array
    {
        $inscriptos = $curso->inscriptosOrdenados($sexo);

        return [
            'tipo' => $variante,
            'sexo' => $sexo,
            'layout' => $temas->delCurso($curso, $sexo)->layout($variante),
            'alumno' => $variante === 'portada'
                ? ($inscriptos->first()?->alumno ?? new Alumno(['apellido' => 'Apellido', 'nombre' => 'Nombre', 'sexo' => $sexo]))
                : null,
            'alumnos' => $variante === 'grupal' ? $inscriptos->pluck('alumno') : collect(),
        ];
    }
}
