<?php

namespace Database\Factories;

use App\Enums\Rol;
use App\Models\Escuela;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/** @extends Factory<User> */
class UserFactory extends Factory
{
    protected static ?string $password;

    public function definition(): array
    {
        $nombre = fake()->firstNameFemale();

        return [
            'escuela_id' => Escuela::factory(),
            'name' => $nombre.' '.fake()->lastName(),
            'nombre_visible' => 'Seño '.$nombre,
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
            'rol' => Rol::Maestra,
            'activo' => true,
        ];
    }

    /** Lo suma a su escuela (la tabla escuela_user) con el rol que le tocó. */
    public function configure(): static
    {
        return $this->afterCreating(function (User $user) {
            if ($user->escuela_id && $user->rol !== Rol::Superadmin) {
                $user->escuelas()->syncWithoutDetaching([$user->escuela_id => ['rol' => $user->rol->value, 'activo' => $user->activo]]);
            }
        });
    }

    public function unverified(): static
    {
        return $this->state(fn () => ['email_verified_at' => null]);
    }

    public function superadmin(): static
    {
        return $this->state(fn () => ['rol' => Rol::Superadmin, 'escuela_id' => null, 'nombre_visible' => null]);
    }

    public function directivo(): static
    {
        return $this->state(fn () => ['rol' => Rol::Directivo]);
    }

    public function maestra(): static
    {
        return $this->state(fn () => ['rol' => Rol::Maestra]);
    }
}
