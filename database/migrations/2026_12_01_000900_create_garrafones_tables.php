<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Kardex de envases retornables por cliente. Responde "¿cuántos
        // garrafones tiene Doña Rosa y desde cuándo?", que es la pérdida de
        // dinero que casi ninguna purificadora controla.
        Schema::create('movimientos_garrafon', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->cascadeOnDelete();
            $table->foreignId('cliente_id')->constrained('clientes')->cascadeOnDelete();
            $table->timestamp('fecha_hora');
            // prestamo | devolucion | perdida | cobrado | ajuste
            $table->string('tipo', 20);
            // Positivo = el cliente se queda con más; negativo = devolvió.
            $table->integer('cantidad');
            $table->integer('saldo_anterior')->default(0);
            $table->integer('saldo_nuevo')->default(0);
            $table->foreignId('venta_id')->nullable()->constrained('ventas')->nullOnDelete();
            $table->foreignId('jornada_ruta_id')->nullable()->constrained('jornadas_ruta')->nullOnDelete();
            $table->decimal('monto_cobrado', 12, 2)->default(0); // si se cobró el envase perdido
            $table->string('concepto')->nullable();
            $table->foreignId('registrado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['empresa_id', 'cliente_id', 'fecha_hora']);
            $table->index(['empresa_id', 'tipo']);
        });

        // Kardex de inventario de planta (agua embotellada e insumos).
        Schema::create('movimientos_inventario', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->cascadeOnDelete();
            $table->foreignId('producto_id')->constrained('productos')->restrictOnDelete();
            $table->timestamp('fecha_hora');
            // produccion | compra | salida_ruta | retorno_ruta | venta_planta
            // | merma | ajuste
            $table->string('tipo', 20);
            // Positivo entra a planta, negativo sale.
            $table->decimal('cantidad', 12, 2);
            $table->decimal('existencia_anterior', 12, 2)->default(0);
            $table->decimal('existencia_nueva', 12, 2)->default(0);
            $table->decimal('costo_unitario', 12, 2)->default(0);
            $table->foreignId('venta_id')->nullable()->constrained('ventas')->nullOnDelete();
            $table->foreignId('jornada_ruta_id')->nullable()->constrained('jornadas_ruta')->nullOnDelete();
            $table->string('concepto')->nullable();
            $table->foreignId('registrado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['empresa_id', 'producto_id', 'fecha_hora']);
            $table->index(['empresa_id', 'tipo']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('movimientos_inventario');
        Schema::dropIfExists('movimientos_garrafon');
    }
};
