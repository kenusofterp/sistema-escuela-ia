<?php

namespace Database\Factories;

use App\Models\Curso;
use App\Models\Escuela;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Curso> */
class CursoFactory extends Factory
{
    public function definition(): array
    {
        return [
            'escuela_id' => Escuela::factory(),
            'user_id' => null,
            'anio_lectivo' => now()->year,
            'grado_id' => fake()->numberBetween(1, 7), // ids de 1° a 7° (los crea la migración)
            'division' => fake()->unique()->bothify('?#'),
            'turno' => fake()->randomElement(['manana', 'tarde']),
        ];
    }
}
