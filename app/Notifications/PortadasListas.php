<?php

namespace App\Notifications;

use App\Models\Generacion;
use Illuminate\Notifications\Notification;

class PortadasListas extends Notification
{
    public function __construct(public Generacion $generacion) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'generacion_id' => $this->generacion->id,
            'curso_id' => $this->generacion->curso_id,
            'tipo' => $this->generacion->tipo->value,
            'mensaje' => $this->generacion->tipo->etiqueta().' lista para descargar.',
        ];
    }
}
