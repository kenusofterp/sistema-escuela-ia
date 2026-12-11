<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Conceptos que se cobran todos los años (cooperadora) y pasan solos al curso del año siguiente. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('conceptos_cobro', function (Blueprint $t) {
            $t->boolean('se_repite')->default(false)->after('tipo');
        });
    }

    public function down(): void
    {
        Schema::table('conceptos_cobro', function (Blueprint $t) {
            $t->dropColumn('se_repite');
        });
    }
};
