<?php

namespace App\Jobs;

use App\Models\Generacion;
use App\Notifications\PortadasListas;
use App\Services\GeneradorPortadas;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class GenerarPortadasCurso implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 300;

    public function __construct(public int $generacionId) {}

    /**
     * Genera ya mismo, dentro del pedido, sin esperar al worker de la cola
     * (botón "Generar ahora"). El trabajo que quedó en la cola después no hace nada.
     */
    public static function ahora(Generacion $generacion): void
    {
        set_time_limit(0);
        $trabajo = new self($generacion->id);
        try {
            app()->call([$trabajo, 'handle']);
        } catch (Throwable $e) {
            report($e);
            $trabajo->failed($e);
        }
    }

    public function handle(GeneradorPortadas $generador): void
    {
        // La toma solo si sigue pendiente: si la borraron, o ya la generó
        // otro (el botón "Generar ahora" o el worker), no hace nada.
        $tomada = Generacion::withoutGlobalScopes()->whereKey($this->generacionId)->where('estado', 'pendiente')
            ->update(['estado' => 'procesando', 'progreso' => 5]);
        if (! $tomada) {
            return;
        }
        $generacion = Generacion::withoutGlobalScopes()->findOrFail($this->generacionId);

        $generador->procesar($generacion, fn (int $p) => $generacion->update(['progreso' => $p]));

        $generacion->user?->notify(new PortadasListas($generacion));
    }

    public function failed(?Throwable $e): void
    {
        Generacion::withoutGlobalScopes()->whereKey($this->generacionId)->update([
            'estado' => 'error',
            'error' => mb_substr((string) $e?->getMessage(), 0, 2000),
        ]);
    }
}
