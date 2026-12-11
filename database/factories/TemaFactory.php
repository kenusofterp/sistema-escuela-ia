<?php

namespace Database\Factories;

use App\Enums\Sexo;
use App\Models\Tema;
use App\Services\LayoutsBase;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Tema> */
class TemaFactory extends Factory
{
    public function definition(): array
    {
        return [
            'escuela_id' => null,
            'user_id' => null,
            'nombre' => 'Tema '.fake()->word(),
            'para_sexo' => Sexo::Varon,
            'layout_portada' => LayoutsBase::basicoPortada(),
            'layout_grupal' => LayoutsBase::basicoGrupal(Sexo::Varon),
            'activo' => true,
        ];
    }
}
