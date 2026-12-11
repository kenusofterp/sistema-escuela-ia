<?php

namespace Database\Seeders;

use App\Enums\Sexo;
use App\Enums\TipoImagen;
use App\Models\Imagen;
use App\Models\Tema;
use App\Services\LayoutsBase;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;

/**
 * Temas base globales (escuela_id null), con ilustraciones originales.
 * Idempotente: se puede correr de nuevo sin duplicar (php artisan db:seed --class=TemasBaseSeeder).
 */
class TemasBaseSeeder extends Seeder
{
    public function run(): void
    {
        $espacio = [
            'ilustracion' => $this->imagen('Espacio (panel)', 'espacio-panel.svg', TipoImagen::Dibujo),
            'banda' => $this->imagen('Espacio (banda)', 'espacio-banda.svg', TipoImagen::Fondo),
        ];
        $flores = [
            'ilustracion' => $this->imagen('Flores y mariposas (panel)', 'flores-panel.svg', TipoImagen::Dibujo),
            'banda' => $this->imagen('Flores (banda)', 'flores-banda.svg', TipoImagen::Fondo),
        ];

        $azul = ['fondo' => '#eef4ff', 'primario' => '#1a3a7a', 'secundario' => '#e65100', 'claro' => '#ffffff'];
        $rosa = ['fondo' => '#fff0f6', 'primario' => '#6a1b9a', 'secundario' => '#d81b60', 'claro' => '#ffffff'];

        $this->tema('Espacio', Sexo::Varon,
            LayoutsBase::portadaIlustrada($espacio, $azul),
            LayoutsBase::grupalIlustrada(Sexo::Varon, $espacio, $azul));

        $this->tema('Flores y mariposas', Sexo::Mujer,
            LayoutsBase::portadaIlustrada($flores, $rosa),
            LayoutsBase::grupalIlustrada(Sexo::Mujer, $flores, $rosa));

        $this->tema('Básico (varones)', Sexo::Varon, LayoutsBase::basicoPortada(), LayoutsBase::basicoGrupal(Sexo::Varon));
        $this->tema('Básico (mujeres)', Sexo::Mujer, LayoutsBase::basicoPortada(), LayoutsBase::basicoGrupal(Sexo::Mujer));
    }

    private function imagen(string $nombre, string $archivo, TipoImagen $tipo): int
    {
        $path = "globales/temas/{$archivo}";
        Storage::disk('local')->put($path, file_get_contents(__DIR__."/temas/{$archivo}"));

        return Imagen::withoutGlobalScopes()->updateOrCreate(
            ['escuela_id' => null, 'path' => $path],
            ['nombre' => $nombre, 'tipo' => $tipo, 'mime' => 'image/svg+xml', 'user_id' => null],
        )->id;
    }

    private function tema(string $nombre, Sexo $sexo, array $portada, array $grupal): void
    {
        Tema::withoutGlobalScopes()->updateOrCreate(
            ['escuela_id' => null, 'nombre' => $nombre],
            ['para_sexo' => $sexo, 'layout_portada' => $portada, 'layout_grupal' => $grupal, 'activo' => true],
        );
    }
}
