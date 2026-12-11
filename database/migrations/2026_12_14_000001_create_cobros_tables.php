<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cobros y gastos por curso. Los montos van en centavos enteros.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('conceptos_cobro', function (Blueprint $t) {
            $t->id();
            $t->foreignId('escuela_id')->constrained()->cascadeOnDelete();
            $t->foreignId('curso_id')->constrained()->cascadeOnDelete();
            $t->string('nombre', 120);
            $t->text('descripcion')->nullable();
            $t->string('tipo', 20); // unico | mensual
            $t->bigInteger('monto_centavos');
            $t->string('color', 20)->default('sky');
            $t->unsignedInteger('orden')->default(0);
            $t->timestamp('archivado_at')->nullable();
            $t->timestamps();
            $t->softDeletes();
            $t->index(['curso_id', 'deleted_at']);
        });

        Schema::create('cuotas_concepto', function (Blueprint $t) {
            $t->id();
            $t->foreignId('concepto_id')->constrained('conceptos_cobro')->cascadeOnDelete();
            $t->string('etiqueta', 60);
            $t->date('periodo')->nullable();
            $t->bigInteger('monto_centavos');
            $t->date('vencimiento')->nullable();
            $t->unsignedInteger('orden')->default(0);
            $t->timestamps();
        });

        Schema::create('ajustes_alumno_concepto', function (Blueprint $t) {
            $t->id();
            $t->foreignId('concepto_id')->constrained('conceptos_cobro')->cascadeOnDelete();
            $t->foreignId('alumno_id')->constrained()->cascadeOnDelete();
            $t->string('tipo', 20); // exento | monto
            $t->bigInteger('monto_centavos')->nullable();
            $t->string('motivo', 200)->nullable();
            $t->timestamps();
            $t->unique(['concepto_id', 'alumno_id']);
        });

        Schema::create('pagos', function (Blueprint $t) {
            $t->id();
            $t->foreignId('escuela_id')->constrained()->cascadeOnDelete();
            $t->foreignId('curso_id')->constrained()->cascadeOnDelete();
            $t->foreignId('alumno_id')->constrained()->cascadeOnDelete();
            $t->date('fecha');
            $t->string('medio', 20);
            $t->bigInteger('total_centavos');
            $t->string('comprobante_path')->nullable();
            $t->string('comprobante_mime', 60)->nullable();
            $t->string('observacion', 300)->nullable();
            $t->foreignId('registrado_por')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->softDeletes();
            $t->index(['curso_id', 'deleted_at']);
        });

        Schema::create('pago_imputaciones', function (Blueprint $t) {
            $t->id();
            $t->foreignId('pago_id')->constrained('pagos')->cascadeOnDelete();
            $t->foreignId('cuota_id')->constrained('cuotas_concepto')->cascadeOnDelete();
            $t->bigInteger('monto_centavos');
            $t->timestamps();
            $t->index('cuota_id');
        });

        Schema::create('gastos', function (Blueprint $t) {
            $t->id();
            $t->foreignId('escuela_id')->constrained()->cascadeOnDelete();
            $t->foreignId('curso_id')->constrained()->cascadeOnDelete();
            $t->foreignId('concepto_id')->nullable()->constrained('conceptos_cobro')->nullOnDelete();
            $t->date('fecha');
            $t->string('descripcion', 200);
            $t->string('categoria', 60)->nullable();
            $t->string('proveedor', 120)->nullable();
            $t->bigInteger('monto_centavos');
            $t->string('comprobante_path')->nullable();
            $t->string('comprobante_mime', 60)->nullable();
            $t->foreignId('registrado_por')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->softDeletes();
            $t->index(['curso_id', 'deleted_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gastos');
        Schema::dropIfExists('pago_imputaciones');
        Schema::dropIfExists('pagos');
        Schema::dropIfExists('ajustes_alumno_concepto');
        Schema::dropIfExists('cuotas_concepto');
        Schema::dropIfExists('conceptos_cobro');
    }
};
