<?php

namespace App\Services;

use App\Models\Alumno;
use App\Models\Curso;
use App\Support\Fuentes;
use Illuminate\Support\Collection;

/**
 * Arma el HTML autocontenido (fuentes, imágenes y fotos en base64, más el
 * renderizador JS) que se imprime a PDF o se muestra como vista previa.
 */
class ArmadorDocumento
{
    public function __construct(private ImagenesInline $inline) {}

    /**
     * @param  Collection<int, array>  $hojas  de PlanificadorHojas
     * @param  bool  $pantalla  true: vista previa escalada al ancho de la ventana
     */
    public function html(Curso $curso, Collection $hojas, bool $pantalla = false): string
    {
        $curso->loadMissing('escuela', 'maestra');

        $alumnos = $hojas->flatMap(fn ($h) => collect($h['alumnos'])->push($h['alumno'])->filter())->unique('id');
        $imagenIds = $hojas->flatMap(fn ($h) => $this->imagenesDelLayout($h['layout']))->all();

        $global = [
            'logo' => $this->inline->logo($curso->escuela),
            'imagenes' => (object) $this->inline->imagenes($imagenIds, $curso->escuela_id),
            'fotos' => (object) $alumnos->mapWithKeys(fn (Alumno $a) => [$a->id => $this->inline->archivo($a->foto_path)])->filter()->all(),
            'tramos' => config('portadas.grilla_tramos'),
        ];

        $paginas = $hojas->map(fn ($h) => [
            'layout' => $h['layout'],
            'campos' => Placeholders::para($curso, $h['alumno']),
            'alumno_id' => $h['alumno']?->id,
            'alumnos' => $h['alumnos']->map(fn (Alumno $a) => ['id' => $a->id, 'nombre' => $a->nombreGrilla()])->values(),
        ])->values();

        return view('portadas.documento', [
            'global' => $global,
            'paginas' => $paginas,
            'pantalla' => $pantalla,
            'css' => Fuentes::css(inline: true).file_get_contents(resource_path('css/hoja.css')),
            'js' => file_get_contents(resource_path('js/portadas/render.js')),
        ])->render();
    }

    /** @return list<int> */
    public function imagenesDelLayout(array $layout): array
    {
        $ids = [];
        if ($id = data_get($layout, 'hoja.fondo.imagen_id')) {
            $ids[] = (int) $id;
        }
        foreach ($layout['elementos'] ?? [] as $el) {
            if (($el['tipo'] ?? null) === 'imagen' && ! empty($el['imagen_id'])) {
                $ids[] = (int) $el['imagen_id'];
            }
        }

        return $ids;
    }
}
