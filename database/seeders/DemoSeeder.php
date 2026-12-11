<?php

namespace Database\Seeders;

use App\Actions\InscribirAlumno;
use App\Models\Alumno;
use App\Models\Curso;
use App\Models\Escuela;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Datos de demo para probar (NO usar en producción). Todas las contraseñas son "password".
 * Uso: php artisan migrate:fresh --seed && php artisan db:seed --class=DemoSeeder
 *
 *   admin@portadas.test           superadmin
 *   directivo@irigoyen.test       directivo Escuela Bernardo de Irigoyen
 *   mariana@irigoyen.test         maestra (1° A mañana y 1° B tarde)
 *   laura@irigoyen.test           maestra (2° A mañana)
 *   directivo@sarmiento.test      directivo Escuela Domingo F. Sarmiento
 */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        User::factory()->superadmin()->create([
            'name' => 'Superadmin',
            'email' => 'admin@portadas.test',
        ]);

        $this->escuela('Escuela Bernardo de Irigoyen', 'Esc. B. de Irigoyen', 'irigoyen', [
            ['Mariana', 'Gómez', [[1, 'A', 'manana'], [1, 'B', 'tarde']]],
            ['Laura', 'Fernández', [[2, 'A', 'manana']]],
        ]);

        $this->escuela('Escuela Domingo F. Sarmiento', 'Esc. Sarmiento', 'sarmiento', [
            ['Silvia', 'Pérez', [[1, 'A', 'manana']]],
            ['Carla', 'Ruiz', [[3, 'B', 'tarde']]],
        ]);
    }

    /** @param list<array{0:string,1:string,2:list<array{0:int,1:string,2:string}>}> $maestras */
    private function escuela(string $nombre, string $corto, string $dominio, array $maestras): void
    {
        $escuela = Escuela::create([
            'nombre' => $nombre,
            'nombre_corto' => $corto,
            'localidad' => 'Posadas',
        ]);

        User::factory()->directivo()->create([
            'escuela_id' => $escuela->id,
            'name' => "Directivo {$corto}",
            'nombre_visible' => null,
            'email' => "directivo@{$dominio}.test",
        ]);

        $anio = now()->year;

        foreach ($maestras as [$nom, $ape, $cursos]) {
            $maestra = User::factory()->maestra()->create([
                'escuela_id' => $escuela->id,
                'name' => "{$nom} {$ape}",
                'nombre_visible' => "Seño {$nom}",
                'email' => mb_strtolower($nom)."@{$dominio}.test",
            ]);

            foreach ($cursos as [$grado, $division, $turno]) {
                $actual = Curso::create([
                    'escuela_id' => $escuela->id, 'user_id' => $maestra->id, 'anio_lectivo' => $anio,
                    'grado_id' => $grado, 'division' => $division, 'turno' => $turno,
                ]);
                Curso::create([
                    'escuela_id' => $escuela->id, 'user_id' => $maestra->id, 'anio_lectivo' => $anio + 1,
                    'grado_id' => min($grado + 1, 7), 'division' => $division, 'turno' => $turno,
                ]);

                $this->alumnos($actual, 12, 11);
            }
        }
    }

    private function alumnos(Curso $curso, int $varones, int $mujeres): void
    {
        $inscribir = new InscribirAlumno;
        $nuevos = Alumno::factory()->count($varones)->varon()->create(['escuela_id' => $curso->escuela_id])
            ->concat(Alumno::factory()->count($mujeres)->mujer()->create(['escuela_id' => $curso->escuela_id]));

        foreach ($nuevos as $alumno) {
            $inscribir($curso, $alumno);
            DemoFotos::para($alumno);
        }
    }
}
