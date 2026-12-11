<?php

namespace App\Actions;

use App\Enums\Rol;
use App\Mail\InvitacionMail;
use App\Mail\SumadaAEscuelaMail;
use App\Models\Escuela;
use App\Models\Invitacion;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Suma a una persona a una escuela.
 * - Si el email no tiene cuenta: le manda una invitación para crearla.
 * - Si ya tiene cuenta (trabaja en otra escuela): la suma directamente a esta
 *   y le avisa por mail. Devuelve null en ese caso.
 */
class InvitarUsuario
{
    public const DIAS_VIGENCIA = 7;

    public function __invoke(Escuela $escuela, string $email, Rol $rol, ?User $invitador = null): ?Invitacion
    {
        $email = Str::lower(trim($email));

        if ($existente = User::where('email', $email)->first()) {
            if ($existente->esSuperadmin()) {
                throw ValidationException::withMessages(['email' => 'Ese email es de un administrador del sistema.']);
            }
            if ($existente->escuelas()->whereKey($escuela->id)->wherePivot('activo', true)->exists()) {
                throw ValidationException::withMessages(['email' => 'Esa persona ya está en esta escuela.']);
            }
            $existente->sumarAEscuela($escuela, $rol);
            Mail::to($email)->send(new SumadaAEscuelaMail($escuela, $rol));

            return null;
        }

        // Una sola invitación vigente por email y escuela: la anterior se reemplaza.
        Invitacion::where('escuela_id', $escuela->id)
            ->where('email', $email)
            ->whereNull('accepted_at')
            ->delete();

        $token = Str::random(48);

        $invitacion = Invitacion::create([
            'escuela_id' => $escuela->id,
            'email' => $email,
            'rol' => $rol,
            'token' => hash('sha256', $token),
            'invitado_por' => $invitador?->id,
            'expires_at' => now()->addDays(self::DIAS_VIGENCIA),
        ]);

        Mail::to($email)->send(new InvitacionMail($invitacion, $token));
        $invitacion->link = route('invitacion.aceptar', $token);

        return $invitacion;
    }
}
