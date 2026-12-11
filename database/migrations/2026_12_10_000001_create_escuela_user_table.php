<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Una persona puede trabajar en varias escuelas, con un rol en cada una.
 * users.escuela_id y users.rol pasan a ser la escuela en la que está
 * trabajando ahora (la elige en el menú) y su rol ahí.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('escuela_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('escuela_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('rol', 20); // directivo / maestra
            $table->boolean('activo')->default(true);
            $table->timestamps();

            $table->unique(['escuela_id', 'user_id']);
        });

        // Los usuarios que ya existían quedan en su escuela con su rol.
        DB::statement("insert into escuela_user (escuela_id, user_id, rol, activo, created_at, updated_at)
            select escuela_id, id, rol, activo, now(), now() from users where escuela_id is not null and rol <> 'superadmin'");
    }

    public function down(): void
    {
        Schema::dropIfExists('escuela_user');
    }
};
