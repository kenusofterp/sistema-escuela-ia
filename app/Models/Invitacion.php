<?php

namespace App\Models;

use App\Enums\Rol;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Sin EscuelaScope: se busca por token desde una ruta pública. */
class Invitacion extends Model
{
    protected $table = 'invitaciones';

    /** Link para aceptar, solo disponible al crearla (el token se guarda hasheado). */
    public ?string $link = null;

    protected $fillable = ['escuela_id', 'email', 'rol', 'token', 'invitado_por', 'expires_at', 'accepted_at'];

    protected function casts(): array
    {
        return [
            'rol' => Rol::class,
            'expires_at' => 'datetime',
            'accepted_at' => 'datetime',
        ];
    }

    public function escuela(): BelongsTo
    {
        return $this->belongsTo(Escuela::class);
    }

    public function vigente(): bool
    {
        return $this->accepted_at === null && $this->expires_at->isFuture();
    }
}
