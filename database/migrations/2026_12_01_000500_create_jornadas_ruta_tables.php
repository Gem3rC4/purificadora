<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Una jornada = la salida de un camión en una ruta un día concreto.
        // Es el centro del cuadre de caja: qué cargó, qué vendió, cuánto
        // debía entregar y cuánto entregó.
        Schema::create('jornadas_ruta', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();   // idempotencia para la app offline
            $table->foreignId('empresa_id')->constrained('empresas')->cascadeOnDelete();
            $table->foreignId('ruta_id')->constrained('rutas')->restrictOnDelete();
            $table->foreignId('repartidor_id')->constrained('empleados')->restrictOnDelete();
            $table->foreignId('ayudante_id')->nullable()->constrained('empleados')->nullOnDelete();
            $table->foreignId('vehiculo_id')->nullable()->constrained('vehiculos')->nullOnDelete();
            $table->date('fecha');
            $table->timestamp('hora_salida')->nullable();
            $table->timestamp('hora_regreso')->nullable();
            // cargada | en_ruta | en_cuadre | cerrada | anulada
            $table->string('estado', 20)->default('cargada');

            // --- Garrafones (se recalculan al cerrar) ---
            $table->integer('garrafones_cargados')->default(0);
            $table->integer('garrafones_vendidos_contado')->default(0);
            $table->integer('garrafones_vendidos_credito')->default(0);
            $table->integer('garrafones_regresados')->default(0);
            $table->integer('vacios_recibidos')->default(0);
            $table->integer('vacios_esperados')->default(0);
            $table->integer('diferencia_garrafones')->default(0);

            // --- Dinero ---
            $table->decimal('monto_ventas_contado', 12, 2)->default(0);
            $table->decimal('monto_ventas_credito', 12, 2)->default(0);
            $table->decimal('monto_cobros', 12, 2)->default(0);   // abonos de créditos anteriores
            $table->decimal('monto_gastos', 12, 2)->default(0);   // gastos en ruta con comprobante
            $table->decimal('monto_debe_entregar', 12, 2)->default(0);
            $table->decimal('monto_entregado', 12, 2)->default(0);
            // Positivo = falta dinero, negativo = sobra.
            $table->decimal('faltante', 12, 2)->default(0);

            // ninguna | descontado_repartidor | perdida_justificada | recontado
            $table->string('resolucion_faltante', 30)->nullable();
            $table->text('nota_cierre')->nullable();

            $table->foreignId('abierta_por')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('cerrada_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cerrada_at')->nullable();
            $table->timestamps();

            $table->index(['empresa_id', 'fecha']);
            $table->index(['empresa_id', 'estado']);
            $table->unique(['ruta_id', 'fecha']);
        });

        Schema::table('descuentos_empleado', function (Blueprint $table) {
            $table->foreign('jornada_ruta_id')->references('id')->on('jornadas_ruta')->nullOnDelete();
        });

        // Qué salió y qué regresó, por producto.
        Schema::create('carga_jornada', function (Blueprint $table) {
            $table->id();
            $table->foreignId('jornada_ruta_id')->constrained('jornadas_ruta')->cascadeOnDelete();
            $table->foreignId('producto_id')->constrained('productos')->restrictOnDelete();
            $table->integer('cantidad_cargada')->default(0);
            $table->integer('cantidad_recargada')->default(0);  // recarga a media ruta
            $table->integer('cantidad_regresada')->default(0);
            $table->integer('cantidad_vendida')->default(0);
            $table->integer('diferencia')->default(0);
            $table->timestamps();

            $table->unique(['jornada_ruta_id', 'producto_id']);
        });

        // Conteo de billetes y monedas al cerrar la ruta.
        Schema::create('conteos_efectivo', function (Blueprint $table) {
            $table->id();
            $table->foreignId('jornada_ruta_id')->constrained('jornadas_ruta')->cascadeOnDelete();
            $table->decimal('denominacion', 10, 2);   // 100, 50, 20, 10, 5, 1, 0.50
            $table->unsignedInteger('cantidad')->default(0);
            $table->decimal('subtotal', 12, 2)->default(0);
            $table->timestamps();

            $table->unique(['jornada_ruta_id', 'denominacion']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('conteos_efectivo');
        Schema::dropIfExists('carga_jornada');

        Schema::table('descuentos_empleado', function (Blueprint $table) {
            $table->dropForeign(['jornada_ruta_id']);
        });

        Schema::dropIfExists('jornadas_ruta');
    }
};
