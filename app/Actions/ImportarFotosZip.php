<?php

namespace App\Actions;

use App\Models\Curso;
use App\Models\User;
use App\Services\ProcesadorFoto;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;
use ZipArchive;

/**
 * Carga en lote: un ZIP con archivos "apellido_nombre.jpg". Empareja cada
 * archivo con un inscripto del curso (sin tildes ni mayúsculas, en cualquier
 * orden de apellido y nombre) y procesa las fotos que coinciden. Las que no
 * coinciden quedan en una carpeta temporal privada para asignarlas a mano
 * (se borra al terminar, o la limpia "portadas:purgar-archivados").
 */
class ImportarFotosZip
{
    public const MAX_ARCHIVOS = 200;

    public const MAX_BYTES_ARCHIVO = 15 * 1024 * 1024;

    private const EXTENSIONES = ['jpg', 'jpeg', 'png', 'webp'];

    public function __construct(private ProcesadorFoto $fotos) {}

    /**
     * @return array{asignadas: list<array{alumno_id:int, alumno:string, archivo:string}>,
     *               sin_match: list<array{archivo:string, path:string}>,
     *               errores: list<string>}
     */
    public function __invoke(Curso $curso, string $zipPath, User $autoriza): array
    {
        $zip = new ZipArchive;
        if ($zip->open($zipPath) !== true) {
            throw ValidationException::withMessages(['zip' => 'No se pudo abrir el ZIP.']);
        }

        $claves = [];
        foreach ($curso->inscriptosOrdenados() as $ins) {
            $claves[self::normalizar($ins->alumno->apellido.' '.$ins->alumno->nombre)] ??= $ins->alumno;
        }
        $temporal = self::carpetaTemporal($curso).'/'.Str::uuid();

        $resultado = ['asignadas' => [], 'sin_match' => [], 'errores' => []];
        $vistos = 0;

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $stat = $zip->statIndex($i);
            $nombre = str_replace('\\', '/', $stat['name']);
            $base = basename($nombre);
            $ext = Str::lower(pathinfo($base, PATHINFO_EXTENSION));

            if (str_ends_with($nombre, '/') || str_starts_with($nombre, '__MACOSX/') || str_starts_with($base, '.') || ! in_array($ext, self::EXTENSIONES, true)) {
                continue;
            }
            if (++$vistos > self::MAX_ARCHIVOS) {
                $resultado['errores'][] = 'El ZIP tiene más de '.self::MAX_ARCHIVOS.' fotos: se procesaron las primeras.';
                break;
            }
            // Protección contra ZIPs "bomba": se mira el tamaño descomprimido antes de leer.
            if ($stat['size'] > self::MAX_BYTES_ARCHIVO) {
                $resultado['errores'][] = "{$base}: es demasiado grande (máximo 15 MB).";

                continue;
            }

            $binario = $zip->getFromIndex($i);
            if ($binario === false) {
                $resultado['errores'][] = "{$base}: no se pudo leer.";

                continue;
            }

            $alumno = $claves[self::normalizar(pathinfo($base, PATHINFO_FILENAME))] ?? null;
            if (! $alumno) {
                $path = $temporal.'/'.count($resultado['sin_match']).'.'.$ext;
                Storage::disk('local')->put($path, $binario);
                $resultado['sin_match'][] = ['archivo' => $base, 'path' => $path];

                continue;
            }

            try {
                $this->fotos->guardarDesdeOriginal($alumno, $binario, $autoriza);
                $resultado['asignadas'][] = ['alumno_id' => $alumno->id, 'alumno' => $alumno->apellidoNombre(), 'archivo' => $base];
            } catch (ValidationException $e) {
                $resultado['errores'][] = "{$base}: ".collect($e->errors())->flatten()->first();
            } catch (Throwable) {
                $resultado['errores'][] = "{$base}: no es una imagen válida.";
            }
        }

        $zip->close();

        return $resultado;
    }

    public static function carpetaTemporal(Curso $curso): string
    {
        return "{$curso->escuela_id}/tmp/fotos-zip/{$curso->id}";
    }

    /** "Pérez García, Juan.JPG" → "garcia_juan_perez" (palabras ordenadas: no importa el orden). */
    public static function normalizar(string $texto): string
    {
        $palabras = array_filter(explode('_', Str::slug(Str::ascii($texto), '_')));
        sort($palabras);

        return implode('_', $palabras);
    }
}
