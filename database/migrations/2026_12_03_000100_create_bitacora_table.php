<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Quién cambió qué. Con una sola persona de confianza no hace
        // falta; con tres empleados, es la única forma de saber quién le
        // puso a un cliente un precio que no era.
        Schema::create('bitacora', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('fecha_hora');
            // creo | cambio | elimino
            $table->string('accion', 10);
            // El nombre en español de lo que se tocó: «producto», «cliente»…
            $table->string('sobre', 40);
            $table->unsignedBigInteger('registro_id')->nullable();
            // Cómo se llamaba la cosa, para poder leer la bitácora aunque
            // el registro ya no exista.
            $table->string('titulo')->nullable();
            // { campo: { antes, despues } }
            $table->json('cambios')->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamps();

            $table->index(['empresa_id', 'fecha_hora']);
            $table->index(['empresa_id', 'sobre']);
            $table->index(['empresa_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bitacora');
    }
};
