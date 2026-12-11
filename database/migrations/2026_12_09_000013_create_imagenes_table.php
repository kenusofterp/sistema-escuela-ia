<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('imagenes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('escuela_id')->nullable()->constrained()->cascadeOnDelete(); // null = global (temas base)
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();     // null = compartida en la escuela
            $table->string('nombre', 120);
            $table->string('tipo', 10); // fondo / dibujo / foto
            $table->string('path');
            $table->string('mime', 60);
            $table->unsignedInteger('ancho_px')->nullable();
            $table->unsignedInteger('alto_px')->nullable();
            $table->timestamp('derechos_aceptados_at')->nullable();
            $table->timestamps();

            $table->index(['escuela_id', 'user_id', 'tipo']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('imagenes');
    }
};
