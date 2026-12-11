<?php

namespace App\Actions;

use App\Enums\TipoGeneracion;
use App\Exceptions\GrillaExcedida;
use App\Jobs\GenerarPortadasCurso;
use App\Models\Curso;
use App\Models\Generacion;
use App\Models\User;
use App\Services\PlanificadorHojas;

/** Registra la generación y la manda a la cola. */
class IniciarGeneracion
{
    public function __construct(private PlanificadorHojas $planificador) {}

    /** @throws GrillaExcedida */
    public function __invoke(Curso $curso, TipoGeneracion $tipo, User $user, array $parametros = []): Generacion
    {
        if (in_array($tipo, [TipoGeneracion::Grupales, TipoGeneracion::Completo], true)) {
            $this->planificador->validarGrupales($curso);
        }

        $generacion = Generacion::create([
            'escuela_id' => $curso->escuela_id,
            'curso_id' => $curso->id,
            'user_id' => $user->id,
            'anio_lectivo' => $curso->anio_lectivo,
            'tipo' => $tipo,
            'parametros' => $parametros ?: null,
            'estado' => 'pendiente',
        ]);

        GenerarPortadasCurso::dispatch($generacion->id);

        return $generacion->refresh();
    }
}
