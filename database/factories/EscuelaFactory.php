<?php

namespace Database\Factories;

use App\Models\Escuela;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Escuela> */
class EscuelaFactory extends Factory
{
    public function definition(): array
    {
        $apellido = fake()->lastName();

        return [
            'nombre' => "Escuela {$apellido}",
            'nombre_corto' => "Esc. {$apellido}",
            'localidad' => fake()->city(),
            'activa' => true,
        ];
    }
}
