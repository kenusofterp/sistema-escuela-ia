<?php

namespace Database\Factories;

use App\Enums\TipoConcepto;
use App\Models\ConceptoCobro;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ConceptoCobro>
 *
 * Solo el concepto, sin cuotas. Para tener las cuotas, crear con App\Actions\Cobros\GuardarConcepto
 * (en los tests: el helper crearConcepto()).
 */
class ConceptoCobroFactory extends Factory
{
    public function definition(): array
    {
        return [
            'nombre' => fake()->randomElement(['Carpeta', 'Salida a la granja', 'Fotocopias', 'Acto']),
            'tipo' => TipoConcepto::Unico,
            'monto_centavos' => 500000,
            'color' => 'sky',
        ];
    }

    public function mensual(): static
    {
        return $this->state(fn () => ['tipo' => TipoConcepto::Mensual, 'nombre' => 'Cooperadora']);
    }
}
