<?php

namespace App\Http\Controllers;

use App\Models\Curso;
use App\Services\EstadoCuentaCurso;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Planillas de Excel de los cobros de un curso. */
class CobrosExportController extends Controller
{
    /** Morosos: una fila por alumno, una columna por concepto con lo adeudado. */
    public function morosos(Request $request, Curso $curso): BinaryFileResponse
    {
        Gate::authorize('view', $curso);

        $estado = new EstadoCuentaCurso($curso);
        $conceptoId = $request->integer('concepto') ?: null;
        $soloVencido = ! $request->boolean('todo');
        $filas = $estado->morosos($conceptoId, $soloVencido);
        $conceptos = $estado->conceptos->when($conceptoId, fn ($c) => $c->where('id', $conceptoId))->values();
        $clave = $soloVencido ? 'vencido' : 'pendiente';

        $archivo = tempnam(sys_get_temp_dir(), 'morosos').'.xlsx';
        $writer = new Writer;
        $writer->openToFile($archivo);
        $negrita = (new Style)->withFontBold(true);

        $writer->addRow(Row::fromValuesWithStyle(
            ['Alumno', ...$conceptos->map(fn ($c) => $c->nombre)->all(), 'Total', 'Detalle'],
            $negrita,
        ));

        foreach ($filas as $f) {
            $detalle = collect($f['conceptos'])->map(function ($d, $cid) use ($estado, $soloVencido) {
                $nombre = $estado->conceptos->firstWhere('id', $cid)?->nombre;

                return $soloVencido && $d['cuotas_vencidas'] ? "{$nombre}: ".implode(', ', $d['cuotas_vencidas']) : $nombre;
            })->join(' · ');

            $writer->addRow(Row::fromValues([
                $f['alumno']->apellidoNombre(),
                ...$conceptos->map(fn ($c) => isset($f['conceptos'][$c->id]) ? $f['conceptos'][$c->id][$clave] / 100 : null)->all(),
                $f['total'] / 100,
                $detalle,
            ]));
        }

        $writer->addRow(Row::fromValuesWithStyle(
            ['Total', ...$conceptos->map(fn ($c) => array_sum(array_map(fn ($f) => $f['conceptos'][$c->id][$clave] ?? 0, $filas)) / 100)->all(),
                array_sum(array_column($filas, 'total')) / 100, ''],
            $negrita,
        ));
        $writer->close();

        $nombre = 'morosos-'.Str::slug($curso->nombre()).'-'.now()->format('Y-m-d').'.xlsx';

        return response()->download($archivo, $nombre)->deleteFileAfterSend();
    }
}
