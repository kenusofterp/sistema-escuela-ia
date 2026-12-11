<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Copiar diseños entre maestras: la dueña lo habilita en su curso, y las
 * imágenes copiadas recuerdan su origen para no duplicarlas al volver a copiar.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cursos', function (Blueprint $table) {
            $table->boolean('permite_copiar_disenos')->default(false);
        });
        Schema::table('imagenes', function (Blueprint $table) {
            $table->foreignId('copiada_de_id')->nullable()->constrained('imagenes')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('imagenes', function (Blueprint $table) {
            $table->dropConstrainedForeignId('copiada_de_id');
        });
        Schema::table('cursos', function (Blueprint $table) {
            $table->dropColumn('permite_copiar_disenos');
        });
    }
};
