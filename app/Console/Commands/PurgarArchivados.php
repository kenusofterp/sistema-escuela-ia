<?php

namespace App\Console\Commands;

use App\Models\Alumno;
use App\Models\Curso;
use App\Models\Generacion;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Privacidad de menores: a los N días (60 por defecto) de archivar un curso
 * se borran sus PDF y las fotos de sus alumnos, salvo los que siguen en la
 * escuela (con una inscripción en un curso que no esté archivado, o archivado
 * hace menos de N días). Las filas de generaciones quedan, sin el archivo.
 */
class PurgarArchivados extends Command
{
    protected $signature = 'portadas:purgar-archivados {--simular : Solo muestra qué se borraría}';

    protected $description = 'Borra fotos y PDF de cursos archivados hace más de 60 días (portadas.dias_retencion_archivado)';

    public function handle(): int
    {
        $simular = (bool) $this->option('simular');
        $disco = Storage::disk('local');
        $limite = now()->subDays((int) config('portadas.dias_retencion_archivado', 60));

        // Corre sin usuario: los scopes por escuela no filtran (ve todas las escuelas).
        $vencidos = Curso::whereNotNull('archivado_at')->where('archivado_at', '<=', $limite)->pluck('id');

        $pdfs = 0;
        Generacion::whereIn('curso_id', $vencidos)->whereNotNull('pdf_path')->each(function (Generacion $g) use ($disco, $simular, &$pdfs) {
            $pdfs++;
            if (! $simular) {
                $disco->delete($g->pdf_path);
                $g->forceFill(['pdf_path' => null])->save();
            }
        });

        // Alumnos de cursos vencidos que no tienen ninguna inscripción "viva".
        $fotos = 0;
        Alumno::withTrashed()->whereNotNull('foto_path')
            ->whereHas('inscripciones', fn ($q) => $q->whereIn('curso_id', $vencidos))
            ->whereDoesntHave('inscripciones.curso', fn ($q) => $q->where(
                fn ($q) => $q->whereNull('archivado_at')->orWhere('archivado_at', '>', $limite)
            ))
            ->each(function (Alumno $a) use ($disco, $simular, &$fotos) {
                $fotos++;
                if (! $simular) {
                    $disco->delete(array_filter([$a->foto_path, $a->foto_original_path]));
                    $a->forceFill(['foto_path' => null, 'foto_original_path' => null, 'foto_recorte' => null])->save();
                }
            });

        // Fotos de ZIPs sin asignar que quedaron olvidadas (más de un día).
        $temporales = 0;
        foreach ($disco->directories() as $escuela) {
            foreach ($disco->allFiles("{$escuela}/tmp") as $archivo) {
                if ($disco->lastModified($archivo) < now()->subDay()->getTimestamp()) {
                    $temporales++;
                    $simular || $disco->delete($archivo);
                }
            }
        }

        $this->info(($simular ? '[simulación] ' : '')."PDF borrados: {$pdfs} · fotos borradas: {$fotos} · temporales: {$temporales}");

        return self::SUCCESS;
    }
}
