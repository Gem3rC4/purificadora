<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Numeración de documentos por empresa. Va en su propia tabla para poder
     * bloquear la fila mientras se asigna el número: dos ventas simultáneas
     * nunca deben llevar el mismo correlativo.
     */
    public function up(): void
    {
        Schema::create('correlativos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->cascadeOnDelete();
            $table->string('documento', 30);   // venta | pedido | cobro | gasto
            $table->string('prefijo', 10)->default('');
            $table->unsignedBigInteger('ultimo')->default(0);
            $table->unsignedTinyInteger('relleno')->default(6);
            $table->timestamps();

            $table->unique(['empresa_id', 'documento']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('correlativos');
    }
};
