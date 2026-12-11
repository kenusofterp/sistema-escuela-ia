<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('alumnos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('escuela_id')->constrained()->cascadeOnDelete();
            $table->string('apellido', 120);
            $table->string('nombre', 120);
            $table->string('nombre_grilla', 40)->nullable();
            $table->enum('sexo', ['varon', 'mujer']);
            $table->string('foto_path')->nullable();
            $table->timestamp('autorizacion_foto_at')->nullable();
            $table->foreignId('autorizacion_foto_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['escuela_id', 'apellido', 'nombre']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('alumnos');
    }
};
