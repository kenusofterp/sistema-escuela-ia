<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('temas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('escuela_id')->nullable()->constrained()->cascadeOnDelete(); // null = global
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();     // null = de la escuela
            $table->string('nombre', 120);
            $table->string('para_sexo', 10)->nullable(); // sugerencia para temas base: varon / mujer
            $table->jsonb('layout_portada');
            $table->jsonb('layout_grupal');
            $table->jsonb('borrador')->nullable(); // autoguardado: {portada: {...}, grupal: {...}}
            $table->unsignedInteger('version')->default(1);
            $table->boolean('activo')->default(true);
            $table->timestamps();

            $table->index(['escuela_id', 'user_id']);
        });

        Schema::table('cursos', function (Blueprint $table) {
            $table->foreign('tema_varones_id')->references('id')->on('temas')->nullOnDelete();
            $table->foreign('tema_mujeres_id')->references('id')->on('temas')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('cursos', function (Blueprint $table) {
            $table->dropForeign(['tema_varones_id']);
            $table->dropForeign(['tema_mujeres_id']);
        });
        Schema::dropIfExists('temas');
    }
};
