<?php

namespace App\Console\Commands;

use App\Enums\Rol;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

/** Crea la cuenta de administrador del sistema (el primer paso con la base vacía). */
class CrearSuperadmin extends Command
{
    protected $signature = 'portadas:crear-superadmin
                            {--email= : Email con el que va a entrar}
                            {--nombre= : Nombre y apellido}
                            {--password= : Contraseña (si no se pasa, se pide sin mostrarla)}';

    protected $description = 'Crea un usuario superadmin (administra todas las escuelas)';

    public function handle(): int
    {
        $email = $this->option('email') ?: text('Email del superadmin', required: true);
        $nombre = $this->option('nombre') ?: text('Nombre y apellido', default: 'Administrador');
        $clave = $this->option('password') ?: password('Contraseña (mínimo 8 caracteres)', required: true);

        $v = Validator::make(compact('email', 'nombre', 'clave'), [
            'email' => ['required', 'email', 'unique:users,email'],
            'nombre' => ['required', 'string', 'max:255'],
            'clave' => ['required', Password::min(8)],
        ]);
        if ($v->fails()) {
            foreach ($v->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $user = User::create([
            'name' => $nombre,
            'email' => strtolower($email),
            'password' => $clave,
            'rol' => Rol::Superadmin,
            'activo' => true,
        ]);
        $user->forceFill(['email_verified_at' => now()])->save();

        $this->info("Listo: {$user->email} es superadmin. Entrá al sistema y cargá la primera escuela.");

        return self::SUCCESS;
    }
}
