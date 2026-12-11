<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cursos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('escuela_id')->constrained('escuelas')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedSmallInteger('anio_lectivo');
            $table->unsignedTinyInteger('grado');
            $table->string('division', 10);
            $table->string('turno', 20);
            // FK a temas se agrega en la fase 2
            $table->unsignedBigInteger('tema_varones_id')->nullable();
            $table->unsignedBigInteger('tema_mujeres_id')->nullable();
            $table->timestamp('archivado_at')->nullable();
            $table->timestamps();

            $table->unique(['escuela_id', 'anio_lectivo', 'grado', 'division', 'turno']);
            $table->index(['user_id', 'anio_lectivo']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cursos');
    }
};
