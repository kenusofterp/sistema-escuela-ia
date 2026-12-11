<?php

namespace Database\Factories;

use App\Enums\Sexo;
use App\Models\Alumno;
use App\Models\Escuela;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Alumno> */
class AlumnoFactory extends Factory
{
    public function definition(): array
    {
        $sexo = fake()->randomElement(Sexo::cases());

        return [
            'escuela_id' => Escuela::factory(),
            'apellido' => fake()->lastName(),
            'nombre' => $sexo === Sexo::Varon ? fake()->firstNameMale() : fake()->firstNameFemale(),
            'sexo' => $sexo,
        ];
    }

    public function varon(): static
    {
        return $this->state(fn () => ['sexo' => Sexo::Varon, 'nombre' => fake()->firstNameMale()]);
    }

    public function mujer(): static
    {
        return $this->state(fn () => ['sexo' => Sexo::Mujer, 'nombre' => fake()->firstNameFemale()]);
    }
}
