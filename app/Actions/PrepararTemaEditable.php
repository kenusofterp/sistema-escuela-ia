<?php

namespace App\Actions;

use App\Enums\Sexo;
use App\Models\Curso;
use App\Models\Tema;
use App\Models\User;
use App\Services\ResolutorTema;
use Illuminate\Support\Facades\Gate;

/**
 * Devuelve el tema del curso para ese sexo listo para editar. Si el curso
 * usa un tema que el usuario no puede modificar (base global, de la escuela
 * o de otra persona), primero lo copia como diseño propio y lo asigna.
 */
class PrepararTemaEditable
{
    public function __construct(private ResolutorTema $resolutor, private ClonarTema $clonar) {}

    public function __invoke(Curso $curso, Sexo $sexo, User $user, ?Tema $partida = null): Tema
    {
        $actual = $partida ?? $this->resolutor->delCurso($curso, $sexo);

        if (! $partida && $actual->exists && $curso->temaIdPara($sexo) === $actual->id && Gate::forUser($user)->allows('update', $actual)) {
            return $actual;
        }

        // Si ya era una copia ("Espacio · 1° A Varones"), se queda solo con "Espacio".
        $nombre = sprintf('%s · %s %s', trim(explode(' · ', $actual->nombre)[0]), $curso->nombre(), $sexo->plural());
        $copia = $actual->exists
            ? ($this->clonar)($actual, $user, $nombre, escuelaId: $curso->escuela_id)
            : Tema::create([
                'escuela_id' => $curso->escuela_id, 'user_id' => $user->id, 'nombre' => $nombre,
                'para_sexo' => $sexo, 'layout_portada' => $actual->layout_portada, 'layout_grupal' => $actual->layout_grupal,
                'layout_extra' => $actual->layout_extra,
            ]);

        $curso->update([$curso->columnaTema($sexo) => $copia->id]);

        return $copia;
    }
}
