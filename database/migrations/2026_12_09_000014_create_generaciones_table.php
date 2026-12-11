<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('generaciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('escuela_id')->constrained()->cascadeOnDelete();
            $table->foreignId('curso_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedSmallInteger('anio_lectivo');
            $table->string('tipo', 30);
            $table->jsonb('parametros')->nullable();
            $table->string('estado', 20)->default('pendiente'); // pendiente / procesando / listo / error
            $table->unsignedTinyInteger('progreso')->default(0);
            $table->text('error')->nullable();
            $table->string('pdf_path')->nullable();
            $table->unsignedInteger('cantidad_hojas')->default(0);
            $table->timestamps();

            $table->index(['curso_id', 'anio_lectivo', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('generaciones');
    }
};
