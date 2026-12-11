<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('accesos_archivos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('escuela_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('tipo', 20);
            $table->unsignedBigInteger('ref_id');
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['tipo', 'ref_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('accesos_archivos');
    }
};
