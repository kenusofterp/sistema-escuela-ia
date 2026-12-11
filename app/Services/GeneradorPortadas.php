<?php

namespace App\Services;

use App\Contracts\PdfRenderer;
use App\Enums\TipoGeneracion;
use App\Models\Curso;
use App\Models\Generacion;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

class GeneradorPortadas
{
    public function __construct(
        private PlanificadorHojas $planificador,
        private ArmadorDocumento $armador,
        private PdfRenderer $pdf,
    ) {}

    /** Genera el archivo de una Generacion ya registrada y la marca como lista. */
    public function procesar(Generacion $generacion, ?callable $progreso = null): Generacion
    {
        $curso = Curso::withoutGlobalScopes()->with('escuela', 'maestra')->findOrFail($generacion->curso_id);
        $hojas = $this->planificador->para($curso, $generacion->tipo, $generacion->parametros ?? []);

        if ($hojas->isEmpty()) {
            throw new RuntimeException('No hay hojas para generar: el curso no tiene alumnos inscriptos.');
        }

        $dir = "generaciones/{$curso->escuela_id}/{$curso->id}";
        $base = now()->format('Ymd_His').'_'.$generacion->id;

        if ($generacion->tipo === TipoGeneracion::ZipPorAlumno) {
            $path = "{$dir}/{$base}.zip";
            $this->zipPorAlumno($curso, $hojas, $path, $progreso);
        } else {
            $path = "{$dir}/{$base}.pdf";
            $progreso && $progreso(20);
            Storage::disk('local')->put($path, $this->pdf->render($this->armador->html($curso, $hojas)));
        }

        $generacion->update([
            'estado' => 'listo',
            'progreso' => 100,
            'pdf_path' => $path,
            'cantidad_hojas' => $hojas->count(),
            'error' => null,
        ]);

        return $generacion;
    }

    private function zipPorAlumno(Curso $curso, Collection $hojas, string $path, ?callable $progreso): void
    {
        $tmp = tempnam(sys_get_temp_dir(), 'portadas');
        $zip = new ZipArchive;
        $zip->open($tmp, ZipArchive::OVERWRITE);

        foreach ($hojas->values() as $i => $hoja) {
            $nombre = Str::slug($hoja['alumno']->apellido.' '.$hoja['alumno']->nombre, '_').'.pdf';
            $zip->addFromString($nombre, $this->pdf->render($this->armador->html($curso, collect([$hoja]))));
            $progreso && $progreso((int) (($i + 1) / $hojas->count() * 95));
        }
        $zip->close();

        Storage::disk('local')->put($path, file_get_contents($tmp));
        @unlink($tmp);
    }
}
