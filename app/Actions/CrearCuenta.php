<?php

namespace App\Actions;

use App\Enums\Rol;
use App\Models\Escuela;
use App\Models\User;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * El administrador crea la cuenta de una maestra o directivo directamente (sin
 * esperar a que acepte una invitación), para poder asignarle cursos enseguida.
 * Si no se escribe contraseña, se genera una y se devuelve para pasársela.
 */
class CrearCuenta
{
    /** @return array<string, array<int, mixed>> */
    public static function reglas(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'nombre_visible' => ['nullable', 'string', 'max:60'],
            'email' => ['required', 'email', 'max:190', 'unique:users,email'],
            'rol' => ['required', 'in:'.Rol::Maestra->value.','.Rol::Directivo->value],
            'password' => ['nullable', 'string', 'min:8', 'max:100'],
        ];
    }

    /** @return array{user: User, clave: ?string} clave = la generada (null si la escribió el admin) */
    public function __invoke(Escuela $escuela, array $input): array
    {
        $input['email'] = Str::lower(trim($input['email'] ?? ''));
        $d = Validator::make($input, self::reglas(), [
            'email.unique' => 'Ya hay una cuenta con ese email. Sumala a la escuela con “Sumar por email”.',
        ])->validate();

        $generada = blank($d['password'] ?? null) ? self::generarClave() : null;

        $user = User::create([
            'name' => trim($d['name']),
            'nombre_visible' => trim($d['nombre_visible'] ?? '') ?: null,
            'email' => $d['email'],
            'password' => $generada ?? $d['password'],
            'rol' => Rol::from($d['rol']),
            'activo' => true,
        ]);
        $user->forceFill(['email_verified_at' => now()])->save();
        $user->sumarAEscuela($escuela, Rol::from($d['rol']));

        return ['user' => $user, 'clave' => $generada];
    }

    /** Fácil de dictar: sin letras que se confunden (0/O, 1/l/I). */
    public static function generarClave(): string
    {
        $letras = 'abcdefghjkmnpqrstuvwxyz';
        $numeros = '23456789';
        $c = '';
        for ($i = 0; $i < 6; $i++) {
            $c .= $letras[random_int(0, strlen($letras) - 1)];
        }
        for ($i = 0; $i < 4; $i++) {
            $c .= $numeros[random_int(0, strlen($numeros) - 1)];
        }

        return ucfirst($c);
    }
}
