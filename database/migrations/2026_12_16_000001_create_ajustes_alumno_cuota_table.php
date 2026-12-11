<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Excepciones de un alumno en cuotas puntuales (por ejemplo, entró en agosto y no paga
 * de marzo a julio). Tienen prioridad sobre la excepción del concepto entero.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ajustes_alumno_cuota', function (Blueprint $t) {
            $t->id();
            $t->foreignId('cuota_id')->constrained('cuotas_concepto')->cascadeOnDelete();
            $t->foreignId('alumno_id')->constrained()->cascadeOnDelete();
            $t->string('tipo', 20); // exento | monto
            $t->bigInteger('monto_centavos')->nullable();
            $t->string('motivo', 200)->nullable();
            $t->timestamps();
            $t->unique(['cuota_id', 'alumno_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ajustes_alumno_cuota');
    }
};
