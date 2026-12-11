<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Grados y divisiones pasan a ser listas que carga el administrador.
 * cursos.grado (0 = Jardín, 1 a 7) pasa a cursos.grado_id: los grados de
 * partida se crean con esos mismos ids, así los cursos existentes no cambian.
 * La división del curso sigue guardada como texto (el nombre elegido de la lista).
 */
return new class extends Migration
{
    private const GRADOS_INICIALES = [0 => 'Jardín', 1 => '1°', 2 => '2°', 3 => '3°', 4 => '4°', 5 => '5°', 6 => '6°', 7 => '7°'];

    public function up(): void
    {
        Schema::create('grados', function (Blueprint $table) {
            $table->id();
            $table->string('nombre', 30)->unique();
            $table->smallInteger('orden')->default(0);
            $table->timestamps();
        });

        Schema::create('divisiones', function (Blueprint $table) {
            $table->id();
            $table->string('nombre', 10)->unique();
            $table->smallInteger('orden')->default(0);
            $table->timestamps();
        });

        $ahora = now();
        foreach (self::GRADOS_INICIALES as $id => $nombre) {
            DB::table('grados')->insert(['id' => $id, 'nombre' => $nombre, 'orden' => $id, 'created_at' => $ahora, 'updated_at' => $ahora]);
        }
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("SELECT setval(pg_get_serial_sequence('grados', 'id'), (SELECT MAX(id) FROM grados))");
        }

        // Divisiones de partida: A a D más las que ya usen los cursos cargados.
        $divisiones = collect(['A', 'B', 'C', 'D'])
            ->merge(DB::table('cursos')->distinct()->orderBy('division')->pluck('division'))
            ->unique()->values();
        foreach ($divisiones as $i => $nombre) {
            DB::table('divisiones')->insert(['nombre' => $nombre, 'orden' => $i + 1, 'created_at' => $ahora, 'updated_at' => $ahora]);
        }

        Schema::table('cursos', function (Blueprint $table) {
            $table->dropUnique(['escuela_id', 'anio_lectivo', 'grado', 'division', 'turno']);
        });
        Schema::table('cursos', function (Blueprint $table) {
            $table->renameColumn('grado', 'grado_id');
        });
        Schema::table('cursos', function (Blueprint $table) {
            $table->unsignedBigInteger('grado_id')->change();
            $table->foreign('grado_id')->references('id')->on('grados')->restrictOnDelete();
            $table->unique(['escuela_id', 'anio_lectivo', 'grado_id', 'division', 'turno']);
        });
    }

    public function down(): void
    {
        Schema::table('cursos', function (Blueprint $table) {
            $table->dropUnique(['escuela_id', 'anio_lectivo', 'grado_id', 'division', 'turno']);
            $table->dropForeign(['grado_id']);
        });
        Schema::table('cursos', function (Blueprint $table) {
            $table->renameColumn('grado_id', 'grado');
        });
        Schema::table('cursos', function (Blueprint $table) {
            $table->unsignedTinyInteger('grado')->change();
            $table->unique(['escuela_id', 'anio_lectivo', 'grado', 'division', 'turno']);
        });

        Schema::dropIfExists('divisiones');
        Schema::dropIfExists('grados');
    }
};
