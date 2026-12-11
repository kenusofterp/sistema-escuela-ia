<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Hoja extra: un tercer diseño, que se imprime una sola vez por sexo (como la
 * grupal) al final del PDF. null = el diseño no tiene hoja extra.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('temas', function (Blueprint $table) {
            $table->jsonb('layout_extra')->nullable()->after('layout_grupal');
        });
    }

    public function down(): void
    {
        Schema::table('temas', function (Blueprint $table) {
            $table->dropColumn('layout_extra');
        });
    }
};
