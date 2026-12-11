<?php

namespace App\Actions;

use App\Enums\Sexo;
use App\Models\Alumno;
use App\Models\Curso;
use App\Models\Inscripcion;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use OpenSpout\Reader\CSV\Options as OpcionesCsv;
use OpenSpout\Reader\CSV\Reader as LectorCsv;
use OpenSpout\Reader\ODS\Reader as LectorOds;
use OpenSpout\Reader\XLSX\Reader as LectorXlsx;
use Throwable;

/**
 * Importación de alumnos desde Excel (.xlsx), LibreOffice (.ods) o CSV.
 * Columnas: apellido, nombre, sexo (V/M) y opcional "nombre en grilla".
 * Primero se arma una vista previa con los errores por fila; recién al
 * confirmar se crean los alumnos (o se reutilizan los ya cargados en la
 * escuela con el mismo apellido y nombre) y se inscriben en el curso.
 */
class ImportarAlumnos
{
    public const MAX_FILAS = 200;

    private const ENCABEZADOS = [
        'apellido' => ['apellido', 'apellidos'],
        'nombre' => ['nombre', 'nombres'],
        'sexo' => ['sexo', 'genero', 'género', 'v/m', 'varon/mujer'],
        'nombre_grilla' => ['nombre en grilla', 'nombre grilla', 'nombre_grilla', 'apodo', 'nombre corto'],
    ];

    public function __construct(private InscribirAlumno $inscribir) {}

    /**
     * @return list<array{fila:int, apellido:string, nombre:string, sexo:?string, nombre_grilla:?string,
     *                    estado:'nuevo'|'existente'|'ya_inscripto'|'error', mensaje:?string, alumno_id:?int}>
     */
    public function vistaPrevia(Curso $curso, string $path, string $extension): array
    {
        $filas = $this->leer($path, Str::lower($extension));
        if ($filas === []) {
            throw ValidationException::withMessages(['archivo' => 'El archivo está vacío.']);
        }

        // ¿La primera fila es de encabezados? Si no, se asume apellido, nombre, sexo, nombre en grilla.
        $columnas = $this->columnas($filas[0]);
        $inicio = $columnas ? 1 : 0;
        $columnas ??= ['apellido' => 0, 'nombre' => 1, 'sexo' => 2, 'nombre_grilla' => 3];
        foreach (['apellido', 'nombre', 'sexo'] as $c) {
            if (! isset($columnas[$c])) {
                throw ValidationException::withMessages(['archivo' => "No encontré la columna «{$c}». La planilla tiene que tener apellido, nombre y sexo."]);
            }
        }

        $existentes = Alumno::query()->get(['id', 'apellido', 'nombre', 'sexo'])
            ->keyBy(fn (Alumno $a) => self::clave($a->apellido, $a->nombre));
        $inscripciones = Inscripcion::query()->where('anio_lectivo', $curso->anio_lectivo)
            ->whereIn('alumno_id', $existentes->pluck('id'))->with('curso')->get()->keyBy('alumno_id');

        $salida = [];
        $vistas = [];
        foreach (array_slice($filas, $inicio, null, true) as $i => $fila) {
            $valor = fn (string $c) => isset($columnas[$c]) ? Str::squish((string) ($fila[$columnas[$c]] ?? '')) : '';
            $r = [
                'fila' => $i + 1,
                'apellido' => $valor('apellido'),
                'nombre' => $valor('nombre'),
                'sexo' => Sexo::desdeTexto($valor('sexo'))?->value,
                'nombre_grilla' => Str::limit($valor('nombre_grilla'), 40, '') ?: null,
                'estado' => 'nuevo',
                'mensaje' => null,
                'alumno_id' => null,
            ];
            if ($r['apellido'] === '' && $r['nombre'] === '' && $valor('sexo') === '') {
                continue; // fila vacía
            }
            if (count($salida) >= self::MAX_FILAS) {
                throw ValidationException::withMessages(['archivo' => 'El archivo tiene más de '.self::MAX_FILAS.' alumnos.']);
            }

            $clave = self::clave($r['apellido'], $r['nombre']);
            $existente = $existentes->get($clave);
            $error = match (true) {
                $r['apellido'] === '' => 'Falta el apellido.',
                $r['nombre'] === '' => 'Falta el nombre.',
                mb_strlen($r['apellido']) > 120 || mb_strlen($r['nombre']) > 120 => 'Apellido o nombre demasiado largo.',
                $r['sexo'] === null => $valor('sexo') === '' ? 'Falta el sexo (V o M).' : "Sexo «{$valor('sexo')}» no válido: usá V o M.",
                isset($vistas[$clave]) => "Repetido: ya aparece en la fila {$vistas[$clave]}.",
                $existente && $existente->sexo->value !== $r['sexo'] => "Ya está cargado en la escuela como {$existente->sexo->etiqueta()}.",
                default => null,
            };
            $vistas[$clave] ??= $r['fila'];

            if ($error) {
                [$r['estado'], $r['mensaje']] = ['error', $error];
            } elseif ($existente) {
                $r['alumno_id'] = $existente->id;
                $ins = $inscripciones->get($existente->id);
                [$r['estado'], $r['mensaje']] = match (true) {
                    $ins && $ins->curso_id === $curso->id => ['ya_inscripto', 'Ya está en este curso: se saltea.'],
                    (bool) $ins => ['error', "Ya está inscripto en {$ins->curso->nombreCompleto()} este año."],
                    default => ['existente', 'Ya estaba cargado en la escuela: se inscribe.'],
                };
            }
            $salida[] = $r;
        }

        return $salida;
    }

    /** Crea e inscribe las filas válidas. Devuelve cuántos alumnos se inscribieron. */
    public function confirmar(Curso $curso, array $filas): int
    {
        return DB::transaction(function () use ($curso, $filas) {
            $n = 0;
            foreach ($filas as $r) {
                if (! in_array($r['estado'] ?? null, ['nuevo', 'existente'], true)) {
                    continue;
                }
                $alumno = $r['estado'] === 'existente'
                    ? Alumno::findOrFail($r['alumno_id'])
                    : Alumno::create([
                        'escuela_id' => $curso->escuela_id,
                        'apellido' => $r['apellido'],
                        'nombre' => $r['nombre'],
                        'sexo' => Sexo::from($r['sexo']),
                        'nombre_grilla' => $r['nombre_grilla'],
                    ]);
                ($this->inscribir)($curso, $alumno);
                $n++;
            }

            return $n;
        });
    }

    private static function clave(string $apellido, string $nombre): string
    {
        return Str::lower(Str::ascii(Str::squish($apellido).'|'.Str::squish($nombre)));
    }

    /** @return array<string,int>|null columna => índice, o null si la fila no son encabezados */
    private function columnas(array $fila): ?array
    {
        $map = [];
        foreach ($fila as $i => $celda) {
            $t = Str::lower(Str::squish((string) $celda));
            foreach (self::ENCABEZADOS as $col => $alias) {
                if (! isset($map[$col]) && in_array($t, $alias, true)) {
                    $map[$col] = $i;
                }
            }
        }

        return isset($map['apellido']) || isset($map['nombre']) ? $map : null;
    }

    /** @return list<array<int, mixed>> filas de la primera hoja */
    private function leer(string $path, string $extension): array
    {
        try {
            $lector = match ($extension) {
                'xlsx' => new LectorXlsx,
                'ods' => new LectorOds,
                'csv', 'txt' => $this->lectorCsv($path),
                default => throw ValidationException::withMessages(['archivo' => 'Formato no soportado: usá .xlsx, .ods o .csv.']),
            };
            $lector->open($path);
            $filas = [];
            foreach ($lector->getSheetIterator() as $hoja) {
                foreach ($hoja->getRowIterator() as $fila) {
                    $filas[] = array_map(fn ($v) => $v instanceof \DateTimeInterface ? $v->format('d/m/Y') : $v, $fila->toArray());
                    if (count($filas) > self::MAX_FILAS + 50) {
                        break;
                    }
                }
                break; // solo la primera hoja
            }
            $lector->close();

            return $filas;
        } catch (ValidationException $e) {
            throw $e;
        } catch (Throwable) {
            throw ValidationException::withMessages(['archivo' => 'No se pudo leer el archivo. ¿Es una planilla válida?']);
        }
    }

    /** Excel en castellano exporta CSV con ";" y en Windows-1252: se detectan los dos. */
    private function lectorCsv(string $path): LectorCsv
    {
        $muestra = (string) file_get_contents($path, length: 8192);
        $primera = strtok($muestra, "\n") ?: '';

        return new LectorCsv(new OpcionesCsv(
            FIELD_DELIMITER: substr_count($primera, ';') > substr_count($primera, ',') ? ';' : (substr_count($primera, "\t") > substr_count($primera, ',') ? "\t" : ','),
            // mb_strcut evita juzgar mal un carácter cortado al final de la muestra.
            ENCODING: mb_check_encoding(mb_strcut($muestra, 0, 8188, 'UTF-8'), 'UTF-8') ? 'UTF-8' : 'Windows-1252',
        ));
    }
}
