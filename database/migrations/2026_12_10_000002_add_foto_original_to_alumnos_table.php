<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * La foto original (achicada, sin metadatos) y el encuadre elegido, para
 * poder volver a ajustar la foto (acercar, mover, girar) después de subida.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('alumnos', function (Blueprint $table) {
            $table->string('foto_original_path')->nullable()->after('foto_path');
            $table->jsonb('foto_recorte')->nullable()->after('foto_original_path');
        });
    }

    public function down(): void
    {
        Schema::table('alumnos', function (Blueprint $table) {
            $table->dropColumn(['foto_original_path', 'foto_recorte']);
        });
    }
};
