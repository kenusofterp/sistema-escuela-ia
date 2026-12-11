<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inscripciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('curso_id')->constrained()->cascadeOnDelete();
            $table->foreignId('alumno_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('anio_lectivo');
            $table->foreignId('tema_id')->nullable()->constrained('temas')->nullOnDelete();
            $table->unsignedSmallInteger('orden')->default(0);
            $table->timestamps();

            $table->unique(['alumno_id', 'anio_lectivo']);
            $table->index(['curso_id', 'orden']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inscripciones');
    }
};
